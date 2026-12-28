<?php

// app/Http/Controllers/Admin/UserController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RecalculateAfterPVImport;
use App\Models\CommissionPeriod;
use App\Models\Genealogy;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\PVHistory;
use App\Models\Rank;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Services\MLM\AdvancedRankCalculator;
use App\Services\MLM\CommissionDistributor;
use App\Services\MLM\TeamPVCalculator;
use App\Support\MlmPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    protected AdvancedRankCalculator $rankCalculator;

    public function __construct(AdvancedRankCalculator $rankCalculator)
    {
        $this->rankCalculator = $rankCalculator;
    }

    public function index(Request $request)
    {
        $staffRoles = AdminCashierController::STAFF_ROLES;

        // Membres MLM = hors staff et hors clients POS (pas encore adhérents)
        $membersBase = fn () => User::query()
            ->where('user_type', 'member')
            ->whereDoesntHave('roles', function ($q) use ($staffRoles) {
                $q->whereIn('name', $staffRoles);
            });

        $query = User::with([
            'rank',
            'package',
            'parrain:id,sponsor_id',
            'genealogy.sponsor:id,sponsor_id',
        ])
            ->where('user_type', 'member')
            ->whereDoesntHave('roles', function ($q) use ($staffRoles) {
                $q->whereIn('name', $staffRoles);
            });

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('sponsor_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filtre unifié (bouton Filtrer) : actifs / inactifs / sans parrain
        if ($request->filled('filter')) {
            match ($request->filter) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                'no_sponsor' => $query->where(function ($q) {
                    $q->whereNull('parrain_id')->orWhere('parrain_id', 0);
                }),
                default => null,
            };
        } else {
            if ($request->filled('status')) {
                $query->where('is_active', $request->status === 'active');
            }

            if ($request->filled('role')) {
                $query->whereHas('roles', function ($q) use ($request) {
                    $q->where('name', $request->role);
                });
            }
        }

        if ($request->filled('package')) {
            $query->where('package_id', $request->package);
        }

        if ($request->filled('kyc_status')) {
            $query->where('kyc_status', $request->kyc_status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        // whereHas (pas User::role) : ne plante pas si un rôle Spatie manque en tests/dev.
        $countByRoleNames = fn (array $names) => User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $names))
            ->count();

        $stats = [
            'total' => $membersBase()->count(),
            'active' => $membersBase()->where('is_active', true)->count(),
            'inactive' => $membersBase()->where('is_active', false)->count(),
            'no_sponsor' => $membersBase()
                ->where(function ($q) {
                    $q->whereNull('parrain_id')->orWhere('parrain_id', 0);
                })
                ->count(),
            'admins' => $countByRoleNames(['admin']),
            'cashiers' => $countByRoleNames(['cashier']),
            'with_package' => $membersBase()->whereNotNull('package_id')->count(),
            'with_kyc' => $membersBase()->where('kyc_status', 'verified')->count(),
            'pending_kyc' => $membersBase()->where('kyc_status', 'pending')->count(),
        ];

        $ranks = Rank::orderBy('level')->get();
        $packages = Package::orderBy('price')->get();
        $kycStatuses = ['not_submitted', 'pending', 'partial', 'verified', 'rejected'];

        $showUsersListPagination = $this->shouldShowAdminUsersListPagination(
            $request->input('search'),
            $users
        );

        return view('admin.users.index', compact(
            'users',
            'stats',
            'ranks',
            'packages',
            'kycStatuses',
            'showUsersListPagination'
        ));
    }

    /**
     * Masquer la pagination pour une recherche par code membre complet (6 chiffres).
     */
    private function shouldShowAdminUsersListPagination(?string $search, $users): bool
    {
        $term = trim((string) $search);
        if ($term !== '' && preg_match('/^\d{6}$/', $term)) {
            return false;
        }

        return $users->hasPages();
    }

    public function show($id)
    {
        $user = User::with([
            'rank',
            'package',
            'wallet',
            'parrain:id,sponsor_id,name,email',
            'genealogy.sponsor:id,sponsor_id,name,email',
        ])->findOrFail($id);

        $parrain = $user->parrain ?? $user->genealogy?->sponsor;

        $filleuls = User::where('parrain_id', $user->id)
            ->where('user_type', 'member')
            ->get();
        $filleulsCount = $filleuls->count();
        $filleulsActifs = $filleuls->where('is_active', true)->count();

        $commissionsStats = [
            'total' => $user->commissions()->where('status', 'paid')->sum('amount'),
            'direct' => $user->commissions()->where('type', 'direct')->where('status', 'paid')->sum('amount'),
            'indirect' => $user->commissions()->where('type', 'indirect')->where('status', 'paid')->sum('amount'),
            'leadership' => $user->commissions()->where('type', 'leadership')->where('status', 'paid')->sum('amount'),
            'retail' => $user->commissions()->where('type', 'retail')->where('status', 'paid')->sum('amount'),
            'pending' => $user->commissions()->where('status', 'pending')->sum('amount'),
            'count' => $user->commissions()->where('status', 'paid')->count(),
        ];

        $rankProgress = $this->rankCalculator->getProgress($user);

        $rankHistory = $user->rankHistory()->with(['oldRank', 'newRank'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $recentTransactions = $user->transactions()
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $recentCommissions = $user->commissions()
            ->with(['fromUser', 'package', 'period'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $tree = $this->buildTree($user, 0, 3);

        $packages = Package::where('is_active', true)->get();

        $parrainReferralCode = $user->parrainSponsorCode();
        $commissionsCount = $commissionsStats['count'] ?? 0;
        $totalCommissions = $commissionsStats['total'] ?? 0;

        // Retour vers le membre parent si on vient d’un clic filleul (?from=).
        $backFromId = (int) request()->query('from');
        $backToUser = ($backFromId > 0 && $backFromId !== (int) $user->id)
            ? User::query()->select(['id', 'name', 'sponsor_id'])->find($backFromId)
            : null;

        return view('admin.users.show', compact(
            'user',
            'parrain',
            'parrainReferralCode',
            'filleuls',
            'filleulsCount',
            'filleulsActifs',
            'commissionsStats',
            'commissionsCount',
            'totalCommissions',
            'rankProgress',
            'rankHistory',
            'recentTransactions',
            'recentCommissions',
            'tree',
            'packages',
            'backToUser'
        ));
    }

    private function buildTree($user, $level, $maxLevel)
    {
        if ($level > $maxLevel) {
            return null;
        }

        $children = User::where('parrain_id', $user->id)
            ->where('user_type', 'member')
            ->get();

        return [
            'user' => $user,
            'level' => $level,
            'children' => $children->map(function ($child) use ($level, $maxLevel) {
                return $this->buildTree($child, $level + 1, $maxLevel);
            })->filter()->values()->toArray(),
        ];
    }

    public function create()
    {
        $ranks = Rank::orderBy('level')->get();
        $packages = Package::orderBy('price')->get();

        return view('admin.users.create', compact('ranks', 'packages'));
    }

    public function store(Request $request)
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'phone' => 'nullable|string|max:20',
            'role' => 'required|in:user,cashier,admin,it_manager',
            'is_active' => 'boolean',
        ];

        if (! in_array($request->role, ['cashier', 'it_manager'], true)) {
            $rules['sponsor_id'] = 'nullable|string|max:20|unique:users,sponsor_id|regex:/^[A-Za-z0-9_-]+$/';
            $rules['package_id'] = 'nullable|exists:packages,id';
            $rules['parrain_code'] = 'nullable|string|exists:users,sponsor_id';
            $rules['rank_id'] = 'nullable|exists:ranks,id';
            $rules['kyc_status'] = 'nullable|in:not_submitted,pending,partial,verified,rejected';
        }

        $request->validate($rules, [
            'sponsor_id.unique' => 'Ce code membre est déjà utilisé.',
            'sponsor_id.regex' => 'Le code membre ne peut contenir que des lettres, chiffres, tirets ou underscores.',
        ]);

        if (! in_array($request->role, ['cashier', 'it_manager'], true) && $request->filled('parrain_code')) {
            $parrainCandidate = User::where('sponsor_id', trim($request->parrain_code))->first();
            if ($parrainCandidate?->hasRole('cashier')) {
                return back()->withInput()->withErrors([
                    'parrain_code' => 'Un caissier ne peut pas être parrain.',
                ]);
            }
        }

        DB::beginTransaction();

        try {
            $role = $request->role;

            if (in_array($role, ['cashier', 'it_manager'], true)) {
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone ?? 'N/A',
                    'password' => Hash::make($request->password),
                    'address' => $request->address ?? null,
                    'city' => $request->city ?? null,
                    'country' => $request->country ?? null,
                    'is_active' => (string) $request->input('is_active') === '1',
                    'sponsor_id' => null,
                    'parrain_id' => null,
                    'rank_id' => null,
                    'rank' => 'Distributeur',
                    'rank_level' => 1,
                    'package_id' => null,
                    'pv_balance' => 0,
                    'bv_balance' => 0,
                    'monthly_pv' => 0,
                    'monthly_bv' => 0,
                    'team_pv' => 0,
                    'team_bv' => 0,
                    'total_team' => 0,
                    'total_sponsors' => 0,
                    'qualified_branches' => 0,
                    'direct_sponsors_count' => 0,
                    'commission_balance' => 0,
                    'total_earnings' => 0,
                    'kyc_status' => 'not_submitted',
                ]);

                // Pas de portefeuille pour caissier / responsable IT

                $user->assignRole($role);

                DB::commit();

                Log::info($role === 'it_manager' ? 'Nouveau responsable IT créé' : 'Nouveau caissier créé', [
                    'admin_id' => auth()->id(),
                    'user_id' => $user->id,
                    'role' => $role,
                ]);

                return redirect()->route('admin.users')
                    ->with('success', $role === 'it_manager'
                        ? 'Responsable IT créé avec succès !'
                        : 'Caissier créé avec succès !');

            } else {
                $parrain = null;
                if ($request->filled('parrain_code')) {
                    $parrain = User::where('sponsor_id', trim($request->parrain_code))->first();
                }

                $sponsorCode = $request->filled('sponsor_id')
                    ? trim($request->sponsor_id)
                    : $this->generateSponsorCode();

                $rankId = $request->rank_id;
                if (! $rankId && $request->package_id) {
                    $package = Package::find($request->package_id);
                    if ($package) {
                        $rank = Rank::where('min_pv', '<=', $package->pv_value)
                            ->orderBy('level', 'desc')
                            ->first();
                        $rankId = $rank?->id;
                    }
                }

                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone ?? 'N/A',
                    'password' => Hash::make($request->password),
                    'address' => $request->address ?? null,
                    'city' => $request->city ?? null,
                    'country' => $request->country ?? null,
                    'rank_id' => $rankId,
                    'rank' => $rankId ? Rank::find($rankId)?->name : 'Distributeur',
                    'rank_level' => $rankId ? Rank::find($rankId)?->level : 1,
                    'package_id' => $request->package_id,
                    'parrain_id' => $parrain?->id,
                    'sponsor_id' => $sponsorCode,
                    'is_active' => (string) $request->input('is_active') === '1',
                    'kyc_status' => $request->kyc_status ?? 'not_submitted',
                    'pv_balance' => $request->package_id ? Package::find($request->package_id)?->pv_value ?? 0 : 0,
                    'bv_balance' => $request->package_id ? Package::find($request->package_id)?->bv_value ?? 0 : 0,
                    'monthly_pv' => $request->package_id ? Package::find($request->package_id)?->pv_value ?? 0 : 0,
                    'monthly_bv' => $request->package_id ? Package::find($request->package_id)?->bv_value ?? 0 : 0,
                ]);

                // Pas de portefeuille à la création : créé au premier dépôt membre

                Genealogy::create([
                    'user_id' => $user->id,
                    'sponsor_id' => $parrain?->id,
                    'parent_id' => $parrain?->id,
                    'level' => $parrain ? ($parrain->genealogy?->level ?? 0) + 1 : 0,
                    'position' => null,
                    'left_count' => 0,
                    'right_count' => 0,
                    'total_children' => 0,
                ]);

                match ($role) {
                    'admin' => $user->assignRole('admin'),
                    'it_manager' => $user->assignRole('it_manager'),
                    default => $user->assignRole('user'),
                };

                if ($parrain) {
                    $parrain->increment('total_sponsors');
                }

                if ($request->package_id) {
                    $createdPackage = Package::find($request->package_id);
                    // Inclut Starter ($30) / Silver ($85) même si pv_value = 0
                    if ($createdPackage && $createdPackage->paysAdhesionSponsorBonus()) {
                        // Membre actif + parrain → sponsor cash déjà payé + historique + notif (+ pv_history)
                        if ($user->is_active && $parrain) {
                            $this->payAdhesionSponsorCommission($user, $createdPackage, 'admin_create');
                        } elseif ((float) $createdPackage->pv_value > 0) {
                            $this->recordPackageAdhesionPvHistory($user, $createdPackage, 'admin_create');
                        }
                    }
                }

                DB::commit();

                try {
                    $user->notify(new WelcomeNotification($parrain?->name));
                } catch (\Exception $e) {
                    Log::error('Error sending welcome notification', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                return redirect()->route('admin.users')
                    ->with('success', "Utilisateur créé avec succès. Code de parrain: {$sponsorCode}");
            }

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur création utilisateur', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'data' => $request->all(),
            ]);

            return back()->withInput()->with('error', 'Erreur: '.$e->getMessage());
        }
    }

    public function edit($id)
    {
        $user = User::with(['rank', 'package'])->findOrFail($id);
        $ranks = Rank::orderBy('level')->get();
        $packages = Package::orderBy('price')->get();
        $users = User::select('id', 'name', 'email', 'sponsor_id')
            ->where('id', '!=', $id)
            ->whereNotNull('sponsor_id')
            ->orderBy('name')
            ->get();

        return view('admin.users.edit', compact('user', 'ranks', 'packages', 'users'));
    }

    /**
     * Mettre à jour un utilisateur
     *
     * CORRECTION 1 : Ne plus écraser le grade si `rank_id` n'est pas fourni
     * CORRECTION 2 : Ne plus recalculer le grade depuis le package
     * CORRECTION 3 : Recalcul SYNCHRONE après changement de parrain
     */
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$id,
            'phone' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'is_active' => 'required|in:0,1',
            'role' => 'required|in:user,cashier,admin,it_manager',
            'created_at' => 'nullable|date',
        ];

        if (! in_array($request->role, ['cashier', 'it_manager'], true)) {
            $rules['sponsor_id'] = 'nullable|string|max:20|unique:users,sponsor_id,'.$id.'|regex:/^[A-Za-z0-9_-]+$/';
            $rules['package_id'] = 'nullable|exists:packages,id';
            $rules['parrain_code'] = 'nullable|string|exists:users,sponsor_id';
            $rules['rank_id'] = 'nullable|exists:ranks,id';
            $rules['kyc_status'] = 'nullable|in:not_submitted,pending,partial,verified,rejected';
        }

        $validated = $request->validate($rules, [
            'sponsor_id.unique' => 'Ce code membre est déjà utilisé.',
            'sponsor_id.regex' => 'Le code membre ne peut contenir que des lettres, chiffres, tirets ou underscores.',
            'created_at.date' => 'La date d’adhésion n’est pas valide.',
        ]);

        // Capturer l'ancien parrain AVANT la modification
        $oldParrainId = $user->getOriginal('parrain_id');
        $parrainChanged = false;

        DB::beginTransaction();

        try {
            $data = [
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone ?: null,
                'country' => $request->country ?: null,
                'city' => $request->city ?: null,
                'address' => $request->address ?: null,
                // Select 0/1 : has('is_active') est toujours vrai → utiliser la valeur
                'is_active' => (string) $request->input('is_active') === '1',
            ];

            if ($request->filled('password')) {
                $request->validate(['password' => 'min:8|confirmed']);
                $data['password'] = Hash::make($request->password);
            }

            if (in_array($request->role, ['cashier', 'it_manager'], true)) {
                $data['sponsor_id'] = null;
                $data['parrain_id'] = null;
                $data['rank_id'] = null;
                $data['rank'] = 'Distributeur';
                $data['rank_level'] = 1;
                $data['package_id'] = null;
                $data['pv_balance'] = 0;
                $data['bv_balance'] = 0;
                $data['monthly_pv'] = 0;
                $data['monthly_bv'] = 0;
                $data['team_pv'] = 0;
                $data['team_bv'] = 0;
                $data['total_team'] = 0;
                $data['total_sponsors'] = 0;
                $data['qualified_branches'] = 0;
                $data['direct_sponsors_count'] = 0;
            } else {
                // Code membre (sponsor_id) — modifiable par l’admin
                if ($request->has('sponsor_id')) {
                    $newCode = trim((string) $request->input('sponsor_id'));
                    $data['sponsor_id'] = $newCode !== '' ? $newCode : null;

                    if ($data['sponsor_id'] !== $user->sponsor_id) {
                        Log::info('Code membre modifié par admin', [
                            'user_id' => $user->id,
                            'old_code' => $user->sponsor_id,
                            'new_code' => $data['sponsor_id'],
                            'admin_id' => auth()->id(),
                        ]);
                    }
                }

                // ============================================================
                // GESTION DU CHANGEMENT DE PARRAIN (par CODE)
                // ============================================================
                if ($request->filled('parrain_code')) {
                    $newParrain = User::where('sponsor_id', $request->parrain_code)->first();

                    if ($newParrain && $newParrain->id != $user->parrain_id) {
                        $parrainChanged = true;
                        $newParrainId = $newParrain->id;

                        // Vérification anti-cycle : le nouveau parrain ne doit pas être un descendant
                        if ($this->isDescendant($user, $newParrain)) {
                            DB::rollBack();

                            return back()->withInput()->withErrors([
                                'parrain_code' => 'Impossible : ce parrain est déjà dans le réseau descendant de cet utilisateur (risque de cycle).',
                            ]);
                        }

                        $data['parrain_id'] = $newParrainId;

                        if ($oldParrainId) {
                            $oldParrain = User::find($oldParrainId);
                            if ($oldParrain) {
                                $oldParrain->decrement('total_sponsors');
                            }
                        }

                        $newParrain->increment('total_sponsors');

                        $genealogy = Genealogy::where('user_id', $user->id)->first();
                        if ($genealogy) {
                            $genealogy->sponsor_id = $newParrain->id;
                            $genealogy->parent_id = $newParrain->id;
                            $genealogy->level = ($newParrain->genealogy?->level ?? 0) + 1;
                            $genealogy->save();
                        }

                        Log::info('Changement de parrain effectué (par code)', [
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'old_parrain_id' => $oldParrainId,
                            'new_parrain_id' => $newParrainId,
                            'new_parrain_code' => $newParrain->sponsor_id,
                            'admin_id' => auth()->id(),
                        ]);
                    }
                }
                // PACKAGE — NE PLUS recalculer le grade ("" = aucun package)
                if ($request->has('package_id')) {
                    $data['package_id'] = $request->filled('package_id')
                        ? (int) $request->package_id
                        : null;
                }

                // GRADE — Ne modifier QUE si explicitement fourni
                $shouldUpdateRank = $request->filled('rank_id') && (int) $request->rank_id > 0;

                if ($shouldUpdateRank) {
                    $rank = Rank::find($request->rank_id);
                    if ($rank) {
                        $data['rank_id'] = $rank->id;
                        $data['rank'] = $rank->name;
                        $data['rank_level'] = $rank->level;

                        Log::info('Grade modifié manuellement', [
                            'user_id' => $user->id,
                            'old_rank' => $user->rank,
                            'new_rank' => $rank->name,
                            'admin_id' => auth()->id(),
                        ]);
                    }
                }

                if ($request->has('kyc_status')) {
                    $data['kyc_status'] = $request->kyc_status;
                }
            }

            $user->update($data);

            // Date d’adhésion = created_at (hors timestamps Eloquent)
            if ($request->filled('created_at')) {
                $newCreatedAt = Carbon::parse($request->input('created_at'));
                if (! $user->created_at || ! $user->created_at->equalTo($newCreatedAt)) {
                    $user->timestamps = false;
                    $user->created_at = $newCreatedAt;
                    if ($user->registered_at) {
                        $user->registered_at = $newCreatedAt;
                    }
                    $user->save();
                    $user->timestamps = true;

                    Log::info('Date d’adhésion modifiée par admin', [
                        'user_id' => $user->id,
                        'created_at' => $newCreatedAt->toDateTimeString(),
                        'admin_id' => auth()->id(),
                    ]);
                }
            }

            $newRole = $request->role;
            $currentRole = $user->roles->first()?->name ?? 'user';
            if ($currentRole !== $newRole) {
                $user->syncRoles([$newRole]);
            }

            $user->load('roles', 'wallet');
            if (! $user->isWalletEligible() && $user->wallet) {
                $user->wallet->delete();
            }

            DB::commit();

            // Recalcul SYNCHRONE après changement de parrain
            if ($parrainChanged) {
                Log::info(' Recalcul synchrone après changement de parrain', [
                    'user_id' => $user->id,
                    'old_parrain_id' => $oldParrainId,
                    'new_parrain_id' => $user->parrain_id,
                ]);

                $this->recalculateAfterParrainChange($user, $oldParrainId);
            }

            return redirect()->route('admin.users.show', $user->id)
                ->with('success', "Utilisateur {$user->name} mis à jour avec succès.".($parrainChanged ? ' Team PV et grades recalculés immédiatement.' : ''));

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating user', [
                'user_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->withInput()->with('error', ' Erreur: '.$e->getMessage());
        }
    }

    /**
     * Vérifier un code de parrain en AJAX (pour le formulaire d'édition)
     */
    public function verifySponsor(Request $request)
    {
        $code = trim($request->query('code', ''));

        if ($code === '') {
            return response()->json([
                'valid' => false,
                'message' => 'Veuillez saisir un code.',
            ]);
        }

        $sponsor = User::where('sponsor_id', $code)->first();

        if (! $sponsor) {
            return response()->json([
                'valid' => false,
                'message' => 'Aucun utilisateur trouvé avec ce code de parrain.',
            ]);
        }

        // Vérifier que ce n'est pas un caissier (pas éligible comme parrain)
        if ($sponsor->hasRole('cashier')) {
            return response()->json([
                'valid' => false,
                'message' => 'Un caissier ne peut pas être parrain.',
            ]);
        }

        return response()->json([
            'valid' => true,
            'id' => $sponsor->id,
            'name' => $sponsor->name,
            'sponsor_id' => $sponsor->sponsor_id,
        ]);
    }

    /**
     * Recalcul synchrone après changement de parrain
     */
    protected function recalculateAfterParrainChange(User $user, ?int $oldParrainId): void
    {
        $teamPVCalculator = app(TeamPVCalculator::class);
        $rankCalculator = app(AdvancedRankCalculator::class);

        $usersToRecalc = [$user->id];

        if ($oldParrainId) {
            $usersToRecalc[] = $oldParrainId;
        }
        if ($user->parrain_id) {
            $usersToRecalc[] = $user->parrain_id;
        }

        $startTime = microtime(true);

        foreach (array_unique($usersToRecalc) as $userId) {
            $u = User::find($userId);
            if (! $u) {
                continue;
            }

            try {
                // 1. Recalculer team_pv
                $teamPVCalculator->updateUser($u);

                // 2. Recalculer les ancêtres
                $teamPVCalculator->updateAncestors($u);

                // 3. Recalculer le grade
                $u->refresh();
                $rankCalculator->clearCache();
                $rankCalculator->recalculateUserRank($u, 'Changement de parrain');

                // 4. Recalculer les grades des ancêtres
                foreach ($teamPVCalculator->getAncestorIds($u) as $ancestorId) {
                    $ancestor = User::find($ancestorId);
                    if (! $ancestor) {
                        continue;
                    }
                    $rankCalculator->clearCache();
                    $rankCalculator->recalculateUserRank($ancestor, 'Ancêtre - Changement parrain');
                }

            } catch (\Exception $e) {
                Log::error('Erreur recalcul changement parrain', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $duration = round(microtime(true) - $startTime, 2);

        Log::info(' Recalcul changement parrain terminé', [
            'users_count' => count($usersToRecalc),
            'duration_seconds' => $duration,
        ]);
    }

    public function destroy($id)
    {
        // Évite un 404 (findOrFail) si double-soumission / membre déjà absent.
        $user = User::find($id);

        if (! $user) {
            return redirect()->route('admin.users')
                ->with('info', 'Cet utilisateur a déjà été supprimé.');
        }

        if (auth()->id() == $user->id) {
            return redirect()->route('admin.users')
                ->with('error', 'Vous ne pouvez pas supprimer votre propre compte.');
        }

        $userName = $user->name;
        $affectedUserIds = [];

        DB::beginTransaction();

        try {
            if ($user->wallet) {
                $user->wallet->delete();
            }

            if ($user->genealogy) {
                $user->genealogy->delete();
            }

            if ($user->avatar && Storage::disk('public')->exists('avatars/'.$user->avatar)) {
                Storage::disk('public')->delete('avatars/'.$user->avatar);
            }

            if ($user->parrain_id) {
                $parrain = User::find($user->parrain_id);
                if ($parrain) {
                    $parrain->decrement('total_sponsors');
                    $affectedUserIds[] = $parrain->id;
                }
            }

            $filleuls = User::where('parrain_id', $user->id)->pluck('id')->toArray();
            foreach ($filleuls as $filleulId) {
                $affectedUserIds[] = $filleulId;
            }

            User::where('parrain_id', $user->id)->update(['parrain_id' => null]);

            // Nettoyer les rôles Spatie (pas de FK cascade sur model_has_roles).
            $user->roles()->detach();
            $user->permissions()->detach();

            $user->delete();

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting user', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);

            // Jamais back() vers /admin/users/{id} : après un échec partiel ou un
            // second essai, la fiche peut ne plus exister → 404.
            return redirect()->route('admin.users')
                ->with('error', 'Erreur lors de la suppression : '.$e->getMessage());
        }

        try {
            if (! empty($affectedUserIds)) {
                RecalculateAfterPVImport::dispatch(
                    array_unique($affectedUserIds),
                    MlmPeriod::current()
                )->onQueue('rank-recalculation');
            }
        } catch (\Exception $e) {
            Log::error('Recalcul après suppression utilisateur échoué', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('User deleted + recalcul dispatché', [
            'user_id' => $id,
            'affected_users' => count($affectedUserIds),
        ]);

        return redirect()->route('admin.users')
            ->with('success', "Utilisateur {$userName} supprimé avec succès.");
    }

    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);

        if (auth()->id() == $user->id) {
            return redirect()->route('admin.users')
                ->with('error', 'Vous ne pouvez pas désactiver votre propre compte.');
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        $status = $user->is_active ? 'activé' : 'désactivé';

        Log::info('User '.$status, [
            'user_id' => $user->id,
            'admin_id' => auth()->id(),
        ]);

        return redirect()->route('admin.users')
            ->with('success', "Utilisateur {$status} avec succès. Recalcul en cours.");
    }

    public function resetPassword($id)
    {
        $user = User::findOrFail($id);
        $newPassword = Str::random(10);

        $user->password = Hash::make($newPassword);
        $user->saveQuietly();

        Log::info('Password reset', [
            'user_id' => $user->id,
            'admin_id' => auth()->id(),
        ]);

        return redirect()->route('admin.users.show', $id)
            ->with('success', "Mot de passe réinitialisé. Nouveau mot de passe: {$newPassword}");
    }

    public function assignPackage(Request $request, $id)
    {
        $request->validate([
            'package_id' => 'required|exists:packages,id',
        ]);

        $user = User::findOrFail($id);
        $package = Package::find($request->package_id);

        $user->package_id = $package->id;
        $user->pv_balance += $package->pv_value;
        $user->bv_balance += $package->bv_value;
        $user->monthly_pv = (float) ($user->monthly_pv ?? 0) + (float) $package->pv_value;
        $user->monthly_bv = (float) ($user->monthly_bv ?? 0) + (float) $package->bv_value;
        $user->save();

        // Inclut Starter ($30) / Silver ($85) même si pv_value = 0
        if ($package->paysAdhesionSponsorBonus()) {
            if ($user->is_active && $user->parrain_id && $user->user_type === 'member') {
                $this->payAdhesionSponsorCommission($user, $package, 'admin_assign_package');
            } elseif ((float) $package->pv_value > 0) {
                $this->recordPackageAdhesionPvHistory($user, $package, 'admin_assign_package');
            }
        }

        // Recalcul SYNCHRONE immédiat
        $teamPVCalculator = app(TeamPVCalculator::class);
        $rankCalculator = app(AdvancedRankCalculator::class);

        $teamPVCalculator->updateUser($user);
        $teamPVCalculator->updateAncestors($user);

        $user->refresh();
        $rankCalculator->clearCache();
        $rankCalculator->recalculateUserRank($user, 'Assignation package');

        Log::info('Package assigned + recalcul synchrone', [
            'user_id' => $user->id,
            'package_id' => $package->id,
        ]);

        return redirect()->route('admin.users.show', $id)
            ->with('success', "Package {$package->name} assigné à {$user->name}. Grade recalculé.");
    }

    public function search(Request $request)
    {
        $query = $request->get('q', '');

        $users = User::where('name', 'like', "%{$query}%")
            ->orWhere('email', 'like', "%{$query}%")
            ->orWhere('sponsor_id', 'like', "%{$query}%")
            ->limit(20)
            ->get(['id', 'name', 'email', 'sponsor_id', 'avatar']);

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    public function export(Request $request)
    {
        $query = User::with(['rank', 'package']);

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('rank')) {
            $query->where('rank_id', $request->rank);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $users = $query->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="users_'.date('Y-m-d').'.csv"',
        ];

        $callback = function () use ($users) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                'ID', 'Name', 'Email', 'Phone', 'Referral Code', 'Sponsor',
                'Rank', 'Level', 'Package', 'PV', 'BV', 'Monthly PV', 'Monthly BV',
                'Team PV', 'Team BV', 'Status', 'KYC', 'Role', 'Registration Date',
            ]);

            foreach ($users as $user) {
                $parrain = User::find($user->parrain_id);
                $role = $user->roles->first()?->name ?? 'user';

                fputcsv($file, [
                    $user->id,
                    $user->name,
                    $user->email,
                    $user->phone ?? '',
                    $user->sponsor_id ?? 'N/A',
                    $parrain?->name ?? 'None',
                    $user->rank?->name ?? 'Distributor',
                    $user->rank?->level ?? 1,
                    $user->package?->name ?? 'None',
                    $user->pv_balance ?? 0,
                    $user->bv_balance ?? 0,
                    $user->monthly_pv ?? 0,
                    $user->monthly_bv ?? 0,
                    $user->team_pv ?? 0,
                    $user->team_bv ?? 0,
                    $user->is_active ? 'Active' : 'Inactive',
                    $user->kyc_status ?? 'Not submitted',
                    $role,
                    $user->created_at?->format('d/m/Y H:i') ?? '',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getPathname(), 'r');

        $header = fgetcsv($handle);

        $imported = 0;
        $errors = [];

        while (($row = fgetcsv($handle)) !== false) {
            $data = array_combine($header, $row);

            try {
                if (User::where('email', $data['email'])->exists()) {
                    $errors[] = "Email {$data['email']} already exists";

                    continue;
                }

                $parrain = null;
                if (! empty($data['parrain_email'])) {
                    $parrain = User::where('email', $data['parrain_email'])->first();
                }

                $sponsorCode = $this->generateSponsorCode();

                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => Hash::make(Str::random(12)),
                    'sponsor_id' => $sponsorCode,
                    'parrain_id' => $parrain?->id,
                    'rank' => 'Distributeur',
                    'rank_level' => 1,
                    'is_active' => true,
                    'kyc_status' => 'not_submitted',
                ]);

                // Pas de portefeuille à l'import : créé au premier dépôt membre

                Genealogy::create([
                    'user_id' => $user->id,
                    'sponsor_id' => $parrain?->id,
                    'parent_id' => $parrain?->id,
                    'level' => $parrain ? ($parrain->genealogy?->level ?? 0) + 1 : 0,
                ]);

                $user->assignRole('user');

                $imported++;

            } catch (\Exception $e) {
                $errors[] = "Error for {$data['email']}: ".$e->getMessage();
            }
        }

        fclose($handle);

        Log::info('User import', [
            'imported' => $imported,
            'errors' => count($errors),
        ]);

        $message = "{$imported} users imported successfully.";
        if (! empty($errors)) {
            $message .= ' Errors: '.implode(', ', array_slice($errors, 0, 5));
            if (count($errors) > 5) {
                $message .= ' and '.(count($errors) - 5).' more errors.';
            }
        }

        return redirect()->route('admin.users')
            ->with('success', $message);
    }

    /**
     * Vérifie si $candidat est un descendant de $user (pour éviter les cycles MLM)
     * Remonte la chaîne des parrains depuis $candidat.
     * Si on retombe sur $user, c'est un cycle → true.
     */
    private function isDescendant(User $user, User $candidat): bool
    {
        // Un utilisateur ne peut pas être son propre descendant
        if ($user->id === $candidat->id) {
            return true;
        }

        $current = $candidat;
        $maxDepth = 100; // sécurité anti-boucle infinie
        $depth = 0;

        while ($current && $current->parrain_id && $depth < $maxDepth) {
            if ((int) $current->parrain_id === (int) $user->id) {
                return true;
            }
            $current = User::find($current->parrain_id);
            $depth++;
        }

        return false;
    }

    private function generateSponsorCode(): string
    {
        $prefix = '51';

        $lastCode = User::where('sponsor_id', 'LIKE', '51%')
            ->orderBy('sponsor_id', 'desc')
            ->first();

        if ($lastCode) {
            $lastNumber = (int) substr($lastCode->sponsor_id, 2);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1671;
        }

        $maxAttempts = 100;
        $attempts = 0;
        $sponsorCode = $prefix.str_pad($newNumber, 4, '0', STR_PAD_LEFT);

        while (User::where('sponsor_id', $sponsorCode)->exists() && $attempts < $maxAttempts) {
            $newNumber++;
            $sponsorCode = $prefix.str_pad($newNumber, 4, '0', STR_PAD_LEFT);
            $attempts++;
        }

        if ($attempts >= $maxAttempts) {
            $random = rand(1000, 9999);
            $sponsorCode = $prefix.$random;
            while (User::where('sponsor_id', $sponsorCode)->exists()) {
                $random = rand(1000, 9999);
                $sponsorCode = $prefix.$random;
            }
        }

        return $sponsorCode;
    }

    /**
     * Enregistre le PV package en historique pour le calcul Direct / Indirect / Leadership.
     */
    private function recordPackageAdhesionPvHistory(User $user, Package $package, string $source): void
    {
        try {
            $period = MlmPeriod::current();
            $history = PVHistory::create([
                'user_id' => $user->id,
                'amount' => (float) $package->pv_value,
                'date' => now()->toDateString(),
                'period' => $period,
                'type' => 'personal',
                'notes' => "Adhésion package {$package->name} (source: {$source})",
                'created_by' => auth()->id() ?? $user->id,
            ]);
            $history->status = 'posted';
            $history->saveQuietly();
        } catch (\Throwable $e) {
            Log::error('Admin adhesion PVHistory failed', [
                'user_id' => $user->id,
                'package_id' => $package->id,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Crée l’order d’adhésion + sponsor bonus cash déjà payé (historique + notif) + pv_history.
     */
    private function payAdhesionSponsorCommission(User $user, Package $package, string $source): void
    {
        try {
            $period = CommissionPeriod::findOrCreateForValue(MlmPeriod::current());

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'ADM-'.date('Ymd').'-'.strtoupper(Str::random(6)),
                'subtotal' => $package->price ?? 0,
                'tax' => 0,
                'shipping' => 0,
                'discount' => 0,
                'total' => $package->price ?? 0,
                'total_pv' => $package->pv_value ?? 0,
                'status' => 'completed',
                'payment_status' => 'completed',
                'payment_method' => 'admin',
                'paid_at' => now(),
                'source' => 'membership',
                'created_by' => auth()->id(),
                'metadata' => [
                    'is_membership' => true,
                    'admin_registration' => true,
                    'source_action' => $source,
                ],
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'package_id' => $package->id,
                'name' => $package->name,
                'sku' => 'PKG-'.$package->slug,
                'quantity' => 1,
                'price' => $package->price ?? 0,
                'total' => $package->price ?? 0,
                'pv_value' => $package->pv_value ?? 0,
                'bv_value' => $package->bv_value ?? 0,
            ]);

            // PV déjà sur le profil — commissionsOnly = sponsor + pv_history
            app(CommissionDistributor::class)->distributeCommissions(
                $user->fresh(['parrain']),
                $package,
                $order->id,
                $period,
                true
            );
        } catch (\Throwable $e) {
            Log::error('Admin adhesion sponsor commission failed', [
                'user_id' => $user->id,
                'package_id' => $package->id,
                'source' => $source,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            // Fallback : au moins le PV pour D/I/L
            $this->recordPackageAdhesionPvHistory($user, $package, $source.'_fallback');
        }
    }
}
