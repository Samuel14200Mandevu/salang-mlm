<?php

namespace App\Support;

use App\Helpers\NotificationHelper;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Withdrawal;
use Carbon\Carbon;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class NotificationPresenter
{
    public const CATEGORIES = [
        'all' => 'Toutes',
        'announcement' => 'Annonces',
        'finance' => 'Finances',
        'account' => 'Compte',
        'network' => 'Réseau',
        'orders' => 'Commandes',
        'other' => 'Autres',
    ];

    public function __construct(protected DatabaseNotification $notification) {}

    public static function make(DatabaseNotification $notification): self
    {
        return new self($notification);
    }

    public function data(): array
    {
        return is_array($this->notification->data) ? $this->notification->data : [];
    }

    public function type(): string
    {
        return (string) ($this->data()['type'] ?? class_basename((string) $this->notification->type));
    }

    public function title(): string
    {
        $data = $this->data();

        return (string) ($data['title']
            ?? NotificationHelper::getNotificationPrefix($this->type())
            ?? 'Notification');
    }

    public function message(): string
    {
        return NotificationHelper::getNotificationMessage($this->data());
    }

    public function category(): string
    {
        $data = $this->data();
        $type = $this->type();
        $category = (string) ($data['category'] ?? '');

        if ($category !== '' && array_key_exists($category, self::CATEGORIES)) {
            return $category;
        }

        // Feedback cloche stocké en category=action → Compte
        if ($category === 'action') {
            return 'account';
        }

        if (Str::contains($type, ['staff_announcement', 'announcement'])) {
            return 'announcement';
        }
        if (Str::contains($type, ['commission', 'payment', 'withdrawal', 'wallet', 'deposit'])) {
            return 'finance';
        }
        if (Str::contains($type, ['kyc', 'activation', 'welcome', 'password', 'action_feedback'])) {
            return 'account';
        }
        if (Str::contains($type, ['downline', 'rank', 'network'])) {
            return 'network';
        }
        if (Str::contains($type, ['package', 'order', 'purchase'])) {
            return 'orders';
        }

        return 'other';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category()] ?? self::CATEGORIES['other'];
    }

    public function actionUrl(): ?string
    {
        $data = $this->data();
        $url = $data['url'] ?? $data['action_url'] ?? null;

        if (! is_string($url) || $url === '' || $url === '#') {
            return null;
        }

        return $url;
    }

    public function publicationId(): ?int
    {
        $id = $this->data()['publication_id'] ?? null;

        if ($id === null || $id === '') {
            return null;
        }

        return (int) $id;
    }

    public function isPublicationAnnouncement(): bool
    {
        if ($this->publicationId() !== null) {
            return true;
        }

        return Str::contains(Str::lower($this->type()), 'publication');
    }

    /**
     * Lien d’ouverture réservé aux annonces (publication Services).
     */
    public function openUrl(): ?string
    {
        if (! $this->isPublicationAnnouncement()) {
            return null;
        }

        return route('notifications.open', $this->notification->id);
    }

    /** Annonces / Autres : ouvrir l’origine, pas la page détail. */
    public function isOriginRedirectCategory(): bool
    {
        return in_array($this->category(), ['announcement', 'other'], true);
    }

    /**
     * URL cible pour le feed (Annonces / Autres).
     * Publications → route open (gère suppression) ; sinon action_url.
     */
    public function feedOriginUrl(bool $usePublicationOpenRoute = true): ?string
    {
        if (! $this->isOriginRedirectCategory()) {
            return null;
        }

        if ($usePublicationOpenRoute && $this->isPublicationAnnouncement()) {
            return route('notifications.open', $this->notification->id);
        }

        return $this->actionUrl();
    }

    public function isFinance(): bool
    {
        return $this->category() === 'finance';
    }

    public function isAccount(): bool
    {
        return $this->category() === 'account';
    }

    /**
     * Payload feuille inline (finances ou compte) — même UI que l’historique.
     *
     * @return array<string, mixed>|null
     */
    public function inlineSheetPayload(): ?array
    {
        if ($this->isFinance()) {
            return $this->financeSheetPayload();
        }

        if ($this->isAccount()) {
            return $this->accountSheetPayload();
        }

        return null;
    }

    /**
     * Payload pour la feuille détail (même format que l’historique portefeuille).
     *
     * @return array{
     *     id: int|string,
     *     variant: string,
     *     title: string,
     *     subtitle: string,
     *     icon: string,
     *     amount: string,
     *     type: string,
     *     date: string,
     *     reference: string,
     *     status: string,
     *     detailsTitle?: string,
     *     amountLabel?: string,
     *     typeLabel?: string,
     *     statusLabel?: string
     * }|null
     */
    public function financeSheetPayload(): ?array
    {
        if (! $this->isFinance()) {
            return null;
        }

        $data = $this->data();
        $userId = (int) $this->notification->notifiable_id;

        $withdrawalId = $data['withdrawal_id'] ?? null;
        if ($withdrawalId !== null && $withdrawalId !== '') {
            $withdrawal = Withdrawal::query()
                ->where('user_id', $userId)
                ->find($withdrawalId);

            if ($withdrawal) {
                return $withdrawal->memberDetailPayload();
            }
        }

        $transactionId = $data['transaction_id'] ?? null;
        if ($transactionId !== null && $transactionId !== '') {
            $transaction = Transaction::query()
                ->where('user_id', $userId)
                ->where(function ($q) use ($transactionId) {
                    $q->where('id', $transactionId)
                        ->orWhere('transaction_id', $transactionId)
                        ->orWhere('reference', $transactionId);
                })
                ->first();

            if ($transaction) {
                return $transaction->memberDetailPayload();
            }
        }

        return $this->financeSheetPayloadFromData();
    }

    /**
     * @return array{
     *     id: int|string,
     *     variant: string,
     *     title: string,
     *     subtitle: string,
     *     icon: string,
     *     amount: string,
     *     type: string,
     *     date: string,
     *     reference: string,
     *     status: string
     * }
     */
    protected function financeSheetPayloadFromData(): array
    {
        $data = $this->data();
        $type = Str::lower($this->type());
        $tone = $this->tone();

        $variant = match ($tone) {
            'danger' => 'failed',
            'success' => 'success',
            'warning' => 'pending',
            default => (Str::contains($type, ['reject', 'fail', 'cancel']) ? 'failed' : 'success'),
        };

        $icon = match ($variant) {
            'failed', 'cancelled' => 'x',
            'pending', 'processing' => 'clock',
            default => 'check',
        };

        $amountRaw = $data['amount'] ?? $data['net_amount'] ?? null;
        $amount = is_numeric($amountRaw)
            ? ((Str::contains($type, 'withdrawal') ? '-' : '+').'$'.number_format((float) $amountRaw, 2))
            : '—';

        $typeLabel = match (true) {
            Str::contains($type, 'commission') => NotificationHelper::getCommissionTypeLabel((string) ($data['commission_type'] ?? 'commission')),
            Str::contains($type, 'withdrawal') => NotificationHelper::getPaymentMethodLabel((string) ($data['method'] ?? 'retrait')),
            Str::contains($type, ['payment', 'deposit']) => NotificationHelper::getPaymentMethodLabel((string) ($data['method'] ?? 'dépôt')),
            default => $this->categoryLabel(),
        };

        $reference = (string) ($data['receipt_number']
            ?? $data['transaction_id']
            ?? $data['withdrawal_id']
            ?? $data['commission_id']
            ?? '—');

        $status = match ($variant) {
            'failed' => 'Échoué',
            'cancelled' => 'Annulé',
            'pending' => 'En attente',
            'processing' => 'En traitement',
            'approved' => 'Approuvé',
            default => 'Terminé',
        };

        return [
            'id' => $this->notification->id,
            'variant' => $variant,
            'title' => $this->title(),
            'subtitle' => $this->message(),
            'icon' => $icon,
            'amount' => $amount,
            'type' => $typeLabel,
            'date' => $this->notification->created_at
                ?->locale(app()->getLocale())
                ->translatedFormat('d M Y, H:i') ?? '—',
            'reference' => is_scalar($reference) ? (string) $reference : '—',
            'status' => $status,
            'detailsTitle' => 'Détails de la transaction',
        ];
    }

    /**
     * Feuille Compte dédiée (≠ finances) : message + infos utiles, pas de chrome transaction.
     *
     * @return array{
     *     id: int|string,
     *     tone: string,
     *     icon: string,
     *     category: string,
     *     title: string,
     *     message: string,
     *     date: string,
     *     rows: list<array{label: string, value: string}>,
     *     actionUrl: ?string,
     *     actionLabel: string
     * }|null
     */
    public function accountSheetPayload(): ?array
    {
        if (! $this->isAccount()) {
            return null;
        }

        $type = Str::lower($this->type());
        $tone = $this->tone();

        $icon = match ($tone) {
            'danger' => 'x',
            'warning' => 'clock',
            'success' => 'check',
            default => match (true) {
                Str::contains($type, 'kyc') => 'shield',
                Str::contains($type, 'password') => 'lock',
                Str::contains($type, 'welcome') => 'spark',
                default => 'user',
            },
        };

        $topic = match (true) {
            Str::contains($type, 'kyc') => 'KYC',
            Str::contains($type, 'activation') => 'Activation',
            Str::contains($type, 'welcome') => 'Bienvenue',
            Str::contains($type, 'password') => 'Sécurité',
            Str::contains($type, 'action_feedback') => 'Action',
            default => 'Compte',
        };

        return [
            'id' => $this->notification->id,
            'tone' => $tone,
            'icon' => $icon,
            'category' => $topic,
            'title' => $this->title(),
            'message' => $this->message(),
            'date' => $this->notification->created_at
                ?->locale(app()->getLocale())
                ->translatedFormat('d M Y · H:i') ?? '—',
            'rows' => $this->detailRows(),
            'actionUrl' => $this->actionUrl(),
            'actionLabel' => $this->actionLabel(),
        ];
    }

    public function actionLabel(): string
    {
        $type = Str::lower($this->type());

        if (Str::contains($type, 'publication')) {
            return 'Voir la publication';
        }
        if (Str::contains($type, ['withdrawal', 'retrait'])) {
            return 'Voir le retrait';
        }
        if (Str::contains($type, ['deposit', 'depot', 'wallet'])) {
            return 'Voir le portefeuille';
        }
        if (Str::contains($type, ['order', 'package', 'purchase'])) {
            return 'Voir la commande';
        }
        if (Str::contains($type, ['commission'])) {
            return 'Voir les commissions';
        }

        return 'Ouvrir';
    }

    public function isUnread(): bool
    {
        return $this->notification->read_at === null;
    }

    public function tone(): string
    {
        $data = $this->data();
        $type = $this->type();
        $ui = (string) ($data['ui_type'] ?? $data['ui'] ?? $data['tone'] ?? '');

        if (in_array($ui, ['danger', 'error'], true) || Str::contains($type, ['reject', 'failed', 'error', 'cancelled', 'canceled'])) {
            return 'danger';
        }
        if ($ui === 'warning') {
            return 'warning';
        }
        if ($ui === 'success' || Str::contains($type, ['paid', 'approved', 'verified', 'welcome', 'received'])) {
            return 'success';
        }

        return 'info';
    }

    /**
     * Champs lisibles pour la page détail (hors métadonnées internes).
     *
     * @return list<array{label: string, value: string}>
     */
    public function detailRows(): array
    {
        $data = $this->data();
        $hidden = [
            'type', 'category', 'title', 'message', 'url', 'action_url',
            'ui_type', 'ui', 'tone', 'action', 'icon',
            // Métadonnées internes / techniques (jamais affichées au membre)
            'publication_id', 'expires_at', 'notifiable_type', 'notifiable_id',
            'uuid', 'id', 'mail', 'channels',
        ];

        $labels = [
            'visitor_name' => 'Visiteur',
            'visitor_email' => 'Email',
            'subject' => 'Sujet',
            'contact_message_id' => 'N° message',
            'member_name' => 'Membre',
            'member_email' => 'Email membre',
            'member_code' => 'Code membre',
            'sponsor_id' => 'Code membre',
            'amount' => 'Montant',
            'method' => 'Méthode',
            'transaction_id' => 'Transaction',
            'provider' => 'Fournisseur',
            'failure_count' => 'Échecs',
            'new_rank' => 'Nouveau rang',
            'package_name' => 'Package',
            'price' => 'Prix',
            'commission_type' => 'Type de commission',
            'downline_name' => 'Filleul',
            'level' => 'Niveau',
            'reason' => 'Motif',
            'sponsor_name' => 'Parrain',
        ];

        // Anciennes notifs : member_id (PK) → afficher le vrai code membre (sponsor_id)
        if (
            empty($data['member_code'])
            && empty($data['sponsor_id'])
            && ! empty($data['member_id'])
            && is_numeric($data['member_id'])
        ) {
            $code = User::query()
                ->whereKey((int) $data['member_id'])
                ->value('sponsor_id');
            if (filled($code)) {
                $data['member_code'] = $code;
            }
        }

        $rows = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $hidden, true)) {
                continue;
            }
            // PK interne : jamais affiché (on montre member_code / sponsor_id)
            if ($key === 'member_id') {
                continue;
            }
            // Clés techniques (*_id sauf contact_message_id / transaction_id déjà labellés)
            if (Str::endsWith($key, '_id') && $key !== 'contact_message_id' && $key !== 'transaction_id' && $key !== 'sponsor_id') {
                continue;
            }
            if (is_array($value) || is_object($value) || $value === null || $value === '') {
                continue;
            }

            $display = is_bool($value)
                ? ($value ? 'Oui' : 'Non')
                : (string) $value;

            if (in_array($key, ['amount', 'price'], true) && is_numeric($value)) {
                $display = NotificationHelper::formatAmount((float) $value);
            } elseif (is_string($value) && $this->looksLikeIsoDate($value)) {
                try {
                    $display = Carbon::parse($value)
                        ->timezone(config('app.timezone'))
                        ->locale(app()->getLocale())
                        ->isoFormat('D MMM YYYY · HH:mm');
                } catch (\Throwable) {
                    // garder la valeur brute si parse échoue
                }
            }

            $rows[] = [
                'label' => $labels[$key] ?? Str::of($key)->replace('_', ' ')->title()->toString(),
                'value' => $display,
            ];
        }

        return $rows;
    }

    protected function looksLikeIsoDate(string $value): bool
    {
        return (bool) preg_match(
            '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?([+-]\d{2}:?\d{2}|Z)?)?$/',
            $value
        );
    }
}
