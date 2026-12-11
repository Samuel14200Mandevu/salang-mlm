<?php

namespace App\Support;

use App\Helpers\NotificationHelper;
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
     * URL sûre pour ouvrir le lien (vérifie existence publication côté serveur).
     */
    public function openUrl(): ?string
    {
        if ($this->publicationId() !== null || $this->actionUrl() !== null) {
            return route('notifications.open', $this->notification->id);
        }

        return null;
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
            'member_id' => 'ID membre',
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

        $rows = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $hidden, true)) {
                continue;
            }
            // Clés techniques (*_id sauf contact_message_id déjà labellé)
            if (Str::endsWith($key, '_id') && $key !== 'contact_message_id' && $key !== 'transaction_id' && $key !== 'member_id') {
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
