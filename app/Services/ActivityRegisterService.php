<?php

namespace App\Services;

use App\Models\ActivityEntry;
use App\Models\ActivitySheet;
use App\Models\Consultation;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ActivityRegisterService
{
    /**
     * Ajoute un participant détaillé sous un membre pour une date.
     *
     * @param  array{
     *     name?: string|null,
     *     nom?: string|null,
     *     postnom?: string|null,
     *     prenom?: string|null,
     *     phone?: string|null,
     *     birth_date?: string|null,
     *     gender?: string|null,
     *     address?: string|null,
     *     email?: string|null,
     *     profession?: string|null,
     *     identity_number?: string|null,
     *     invite_type?: string,
     *     notes?: string|null
     * }  $data
     */
    public function addParticipant(
        Carbon|string $date,
        User $member,
        array $data,
        ?User $actor = null,
    ): ActivityEntry {
        $sheet = ActivitySheet::forDate($date, $actor);
        $inviteType = $data['invite_type'] ?? ActivityEntry::INVITE_FORMATION;

        $nom = trim((string) ($data['nom'] ?? ''));
        $postnom = trim((string) ($data['postnom'] ?? ''));
        $prenom = trim((string) ($data['prenom'] ?? ''));
        $fullName = ActivityEntry::composeFullName($nom, $postnom, $prenom);
        if ($fullName === '') {
            $fullName = trim((string) ($data['name'] ?? ''));
        }

        $phone = isset($data['phone']) ? trim((string) $data['phone']) : null;
        if ($phone === '') {
            $phone = null;
        }

        // Anti-doublon : même jour + même parrain + même nom (ou même téléphone)
        $existing = $this->findDuplicateOnSheet(
            sheetId: (int) $sheet->id,
            memberId: (int) $member->id,
            participantName: $fullName,
            phone: $phone,
        );

        if ($existing) {
            $this->fillMissingParticipantProfile($existing, [
                'nom' => $nom,
                'postnom' => $postnom,
                'prenom' => $prenom,
                'phone' => $phone,
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'email' => $data['email'] ?? null,
                'profession' => $data['profession'] ?? null,
                'identity_number' => $data['identity_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($inviteType === ActivityEntry::INVITE_FORMATION && ! $existing->formation_done) {
                $existing->forceFill(['formation_done' => true, 'invite_type' => ActivityEntry::INVITE_FORMATION])->save();
            }

            // wasRecentlyCreated reste false → le contrôleur peut distinguer « déjà présent »
            return $existing;
        }

        $nextOrder = (int) $sheet->entries()
            ->where('member_id', $member->id)
            ->max('sort_order') + 1;

        return ActivityEntry::query()->create([
            'activity_sheet_id' => $sheet->id,
            'member_id' => $member->id,
            'member_code' => $member->sponsor_id,
            'participant_name' => $fullName,
            'participant_nom' => $nom !== '' ? $nom : null,
            'participant_postnom' => $postnom !== '' ? $postnom : null,
            'participant_prenom' => $prenom !== '' ? $prenom : null,
            'participant_phone' => $phone,
            'participant_birth_date' => $data['birth_date'] ?? null,
            'participant_gender' => $data['gender'] ?? null,
            'participant_address' => $data['address'] ?? null,
            'participant_email' => $data['email'] ?? null,
            'participant_profession' => $data['profession'] ?? null,
            'participant_identity_number' => $data['identity_number'] ?? null,
            'sort_order' => $nextOrder,
            'invite_type' => $inviteType,
            'formation_done' => $inviteType === ActivityEntry::INVITE_FORMATION,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * Doublon même feuille + parrain : nom normalisé identique, ou téléphone identique.
     */
    public function findDuplicateOnSheet(
        int $sheetId,
        int $memberId,
        string $participantName,
        ?string $phone = null,
    ): ?ActivityEntry {
        $needle = $this->normalizeName($participantName);
        $phoneDigits = $this->normalizePhone($phone);

        $candidates = ActivityEntry::query()
            ->where('activity_sheet_id', $sheetId)
            ->where('member_id', $memberId)
            ->orderBy('id')
            ->get();

        if ($needle !== '') {
            $byName = $candidates->first(
                fn (ActivityEntry $entry) => $entry->normalizedParticipantName() === $needle
            );
            if ($byName) {
                return $byName;
            }
        }

        if ($phoneDigits !== '') {
            return $candidates->first(function (ActivityEntry $entry) use ($phoneDigits) {
                $candidate = $this->normalizePhone($entry->participant_phone);

                return $candidate !== '' && (
                    $candidate === $phoneDigits
                    || str_contains($candidate, $phoneDigits)
                    || str_contains($phoneDigits, $candidate)
                );
            });
        }

        return null;
    }

    /**
     * Fusionne les doublons (même feuille + membre + nom) : garde la meilleure ligne, supprime le reste.
     *
     * @return array{groups: int, deleted: int, kept: int}
     */
    public function deduplicateExisting(bool $dryRun = false): array
    {
        $entries = ActivityEntry::query()
            ->orderBy('activity_sheet_id')
            ->orderBy('member_id')
            ->orderBy('id')
            ->get();

        $groups = $entries->groupBy(function (ActivityEntry $entry) {
            $name = $entry->normalizedParticipantName();
            if ($name === '') {
                $name = 'id:'.$entry->id;
            }

            return $entry->activity_sheet_id.'|'.$entry->member_id.'|'.$name;
        });

        $deleted = 0;
        $kept = 0;
        $duplicateGroups = 0;

        foreach ($groups as $group) {
            if ($group->count() < 2) {
                continue;
            }

            $duplicateGroups++;
            $sorted = $group
                ->sort(function (ActivityEntry $a, ActivityEntry $b) {
                    $scoreDiff = $this->entryProgressScore($b) <=> $this->entryProgressScore($a);
                    if ($scoreDiff !== 0) {
                        return $scoreDiff;
                    }

                    return $a->id <=> $b->id;
                })
                ->values();
            /** @var ActivityEntry $keeper */
            $keeper = $sorted->first();
            $dupes = $sorted->slice(1);

            if (! $dryRun) {
                foreach ($dupes as $dupe) {
                    $this->mergeEntryInto($keeper, $dupe);
                    $dupe->delete();
                    $deleted++;
                }
                $keeper->save();
            } else {
                $deleted += $dupes->count();
            }

            $kept++;
        }

        return [
            'groups' => $duplicateGroups,
            'deleted' => $deleted,
            'kept' => $kept,
        ];
    }

    protected function entryProgressScore(ActivityEntry $entry): int
    {
        return ((int) $entry->purchase_done) * 8
            + ((int) $entry->consultation_done) * 4
            + ((int) $entry->adhesion_done) * 4
            + ((int) $entry->formation_done) * 1
            + (filled($entry->participant_phone) ? 1 : 0);
    }

    protected function mergeEntryInto(ActivityEntry $keeper, ActivityEntry $dupe): void
    {
        if ($dupe->formation_done && ! $keeper->formation_done) {
            $keeper->formation_done = true;
        }

        if ($dupe->adhesion_done && ! $keeper->adhesion_done) {
            $keeper->adhesion_done = true;
            $keeper->adhesion_user_id = $dupe->adhesion_user_id;
            $keeper->adhesion_at = $dupe->adhesion_at;
        }

        if ($dupe->consultation_done && ! $keeper->consultation_done) {
            $keeper->consultation_done = true;
            $keeper->consultation_id = $dupe->consultation_id;
            $keeper->consultation_at = $dupe->consultation_at;
        }

        if ($dupe->purchase_done && ! $keeper->purchase_done) {
            $keeper->purchase_done = true;
            $keeper->order_id = $dupe->order_id;
            $keeper->purchases_amount = $dupe->purchases_amount;
            $keeper->net_sales_amount = $dupe->net_sales_amount;
            $keeper->validated_amount = $dupe->validated_amount;
            $keeper->purchase_at = $dupe->purchase_at;
        } elseif ($dupe->purchase_done && $keeper->purchase_done) {
            $keeperAmount = (float) ($keeper->purchases_amount ?? 0);
            $dupeAmount = (float) ($dupe->purchases_amount ?? 0);
            if ($dupeAmount > $keeperAmount) {
                $keeper->order_id = $dupe->order_id;
                $keeper->purchases_amount = $dupe->purchases_amount;
                $keeper->net_sales_amount = $dupe->net_sales_amount;
                $keeper->validated_amount = $dupe->validated_amount;
                $keeper->purchase_at = $dupe->purchase_at;
            }
        }

        $this->fillMissingParticipantProfile($keeper, [
            'nom' => $dupe->participant_nom,
            'postnom' => $dupe->participant_postnom,
            'prenom' => $dupe->participant_prenom,
            'phone' => $dupe->participant_phone,
            'birth_date' => $dupe->participant_birth_date?->toDateString(),
            'gender' => $dupe->participant_gender,
            'address' => $dupe->participant_address,
            'email' => $dupe->participant_email,
            'profession' => $dupe->participant_profession,
            'identity_number' => $dupe->participant_identity_number,
            'notes' => $dupe->notes,
        ], persist: false);

        if (! filled($keeper->participant_name) && filled($dupe->participant_name)) {
            $keeper->participant_name = $dupe->participant_name;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function fillMissingParticipantProfile(ActivityEntry $entry, array $data, bool $persist = true): void
    {
        $updates = [];

        $map = [
            'participant_nom' => 'nom',
            'participant_postnom' => 'postnom',
            'participant_prenom' => 'prenom',
            'participant_phone' => 'phone',
            'participant_birth_date' => 'birth_date',
            'participant_gender' => 'gender',
            'participant_address' => 'address',
            'participant_email' => 'email',
            'participant_profession' => 'profession',
            'participant_identity_number' => 'identity_number',
            'notes' => 'notes',
        ];

        foreach ($map as $column => $key) {
            $incoming = $data[$key] ?? null;
            if (! filled($incoming)) {
                continue;
            }
            if (! filled($entry->{$column})) {
                $updates[$column] = $incoming;
            }
        }

        if ($updates === []) {
            return;
        }

        $entry->forceFill($updates);
        if ($persist) {
            $entry->save();
        }
    }

    protected function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
    }

    protected function normalizePhone(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    /**
     * @param  list<string>|string  $participants
     * @return Collection<int, ActivityEntry>
     */
    public function addParticipants(
        Carbon|string $date,
        User $member,
        array|string $participants,
        ?User $actor = null,
        string $inviteType = ActivityEntry::INVITE_FORMATION,
        ?string $phone = null,
    ): Collection {
        $names = is_array($participants) ? $participants : [$participants];
        $created = collect();

        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $created->push($this->addParticipant(
                date: $date,
                member: $member,
                data: [
                    'name' => $name,
                    'phone' => $phone ?? '',
                    'invite_type' => $inviteType,
                ],
                actor: $actor,
            ));
        }

        return $created;
    }

    public function markAdhesion(User $newMember, ?Carbon $at = null, ?ActivityEntry $forcedEntry = null): ?ActivityEntry
    {
        $entry = $forcedEntry;

        if ($entry && $entry->adhesion_done) {
            return $entry;
        }

        if (! $entry) {
            $sponsorId = $newMember->parrain_id;
            if (! $sponsorId) {
                return null;
            }

            // Match téléphone d’abord (plus fiable), puis nom
            if ($newMember->phone) {
                $phone = preg_replace('/\D+/', '', (string) $newMember->phone);
                if ($phone !== '') {
                    $entry = ActivityEntry::query()
                        ->where('member_id', $sponsorId)
                        ->where('adhesion_done', false)
                        ->whereNotNull('participant_phone')
                        ->whereHas('sheet', fn ($q) => $q->whereDate('activity_date', '>=', now()->subDays(14)))
                        ->latest('id')
                        ->get()
                        ->first(function (ActivityEntry $candidate) use ($phone) {
                            $candidatePhone = preg_replace('/\D+/', '', (string) $candidate->participant_phone);

                            return $candidatePhone !== '' && (
                                str_contains($candidatePhone, $phone)
                                || str_contains($phone, $candidatePhone)
                            );
                        });
                }
            }

            if (! $entry) {
                $entry = $this->findBestMatch(
                    memberId: (int) $sponsorId,
                    participantName: $newMember->name,
                    require: fn ($q) => $q->where('adhesion_done', false),
                );
            }
        }

        if (! $entry) {
            return null;
        }

        $entry->forceFill([
            'adhesion_done' => true,
            'adhesion_user_id' => $newMember->id,
            'adhesion_at' => $at ?? now(),
        ])->save();

        return $entry;
    }

    /**
     * Invités du registre en attente d’adhésion (14 derniers jours).
     *
     * @return Collection<int, ActivityEntry>
     */
    public function searchPendingGuests(string $query, int $limit = 12): Collection
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return collect();
        }

        $from = now()->subDays(14)->toDateString();
        $digits = preg_replace('/\D+/', '', $q);

        return ActivityEntry::query()
            ->with(['member:id,name,sponsor_id', 'sheet:id,activity_date'])
            ->where('adhesion_done', false)
            ->whereHas('sheet', fn ($sheet) => $sheet->whereDate('activity_date', '>=', $from))
            ->where(function ($builder) use ($q, $digits) {
                $builder->where('participant_name', 'like', "%{$q}%")
                    ->orWhere('participant_nom', 'like', "%{$q}%")
                    ->orWhere('participant_postnom', 'like', "%{$q}%")
                    ->orWhere('participant_prenom', 'like', "%{$q}%")
                    ->orWhere('participant_phone', 'like', "%{$q}%")
                    ->orWhere('member_code', 'like', "%{$q}%");

                if ($digits !== '') {
                    $builder->orWhere('participant_phone', 'like', "%{$digits}%");
                }
            })
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function markConsultation(Consultation $consultation, ?Carbon $at = null): ?ActivityEntry
    {
        // client_id = membre PV lié à la fiche (pas le patient)
        $memberId = $consultation->client_id;
        $name = $consultation->nom_complet;
        if (! $memberId || ! $name) {
            return null;
        }

        $entry = $this->findBestMatch(
            memberId: (int) $memberId,
            participantName: $name,
            require: fn ($q) => $q->where('consultation_done', false),
        );

        if (! $entry) {
            return null;
        }

        $entry->forceFill([
            'consultation_done' => true,
            'consultation_id' => $consultation->id,
            'consultation_at' => $at ?? now(),
        ])->save();

        return $entry;
    }

    public function markPurchase(Order $order, ?Carbon $at = null): ?ActivityEntry
    {
        $userId = $order->user_id;
        if (! $userId) {
            return null;
        }

        $buyer = User::query()->find($userId);
        if (! $buyer) {
            return null;
        }

        // 1) Achat par un membre issu d'une adhésion liée au registre
        $entry = ActivityEntry::query()
            ->where('adhesion_user_id', $buyer->id)
            ->where('purchase_done', false)
            ->latest('id')
            ->first();

        // 2) Sinon match nom + parrain
        if (! $entry && $buyer->parrain_id) {
            $entry = $this->findBestMatch(
                memberId: (int) $buyer->parrain_id,
                participantName: $buyer->name,
                require: fn ($q) => $q->where('purchase_done', false),
            );
        }

        if (! $entry) {
            return null;
        }

        $amount = (float) ($order->total ?? $order->total_amount ?? 0);

        $entry->forceFill([
            'purchase_done' => true,
            'order_id' => $order->id,
            'purchases_amount' => $amount,
            'net_sales_amount' => $amount,
            'validated_amount' => $entry->validated_amount ?? $amount,
            'purchase_at' => $at ?? now(),
        ])->save();

        return $entry;
    }

    /**
     * @param  callable(Builder): mixed|null  $require
     */
    protected function findBestMatch(int $memberId, string $participantName, ?callable $require = null): ?ActivityEntry
    {
        $needle = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $participantName) ?? ''));
        if ($needle === '') {
            return null;
        }

        $from = now()->subDays(14)->toDateString();

        $query = ActivityEntry::query()
            ->where('member_id', $memberId)
            ->whereHas('sheet', fn ($q) => $q->whereDate('activity_date', '>=', $from))
            ->latest('id');

        if ($require) {
            $require($query);
        }

        /** @var Collection<int, ActivityEntry> $candidates */
        $candidates = $query->limit(40)->get();

        return $candidates->first(function (ActivityEntry $entry) use ($needle) {
            return $entry->normalizedParticipantName() === $needle;
        }) ?? $candidates->first(function (ActivityEntry $entry) use ($needle) {
            $hay = $entry->normalizedParticipantName();

            return $hay !== '' && (str_contains($hay, $needle) || str_contains($needle, $hay));
        });
    }
}
