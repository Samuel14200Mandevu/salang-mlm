<?php

namespace Tests\Feature\Notifications;

use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\ContactMessageReceivedNotification;
use App\Notifications\ActionFeedbackNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Support\NotificationPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private function seedContactNotification(User $user): string
    {
        $message = ContactMessage::query()->create([
            'name' => 'Alice Test',
            'email' => 'alice@example.com',
            'phone' => '+243900000001',
            'subject' => 'Partenariat',
            'message' => 'Je souhaite discuter d’un partenariat commercial avec Salang.',
            'status' => ContactMessage::STATUS_NEW,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
        ]);

        $user->notifyNow(new ContactMessageReceivedNotification($message));

        return $user->notifications()->firstOrFail()->id;
    }

    public function test_user_can_open_notification_center(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifications');
    }

    public function test_member_index_has_no_pagination_and_lists_all(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        for ($i = 0; $i < 3; $i++) {
            $this->seedContactNotification($user);
        }

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertOk();
        $this->assertStringNotContainsString('salang-pagination', $response->getContent());
        $this->assertSame(3, substr_count($response->getContent(), 'Nouveau message contact'));
    }

    public function test_finance_notification_exposes_inline_sheet_payload(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->notifyNow(new PaymentReceivedNotification(25.5, 'mobile_money', 99));

        $notification = $user->notifications()->firstOrFail();
        $payload = NotificationPresenter::make($notification)->financeSheetPayload();

        $this->assertNotNull($payload);
        $this->assertSame('Dépôt reçu', $payload['title']);
        $this->assertStringContainsString('25.50', $payload['amount']);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('data-wallet-tx-open', false)
            ->assertSee('walletTxDetailSheet', false);
    }

    public function test_account_notification_exposes_inline_sheet_payload(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->notifyNow(new ActionFeedbackNotification(
            'Votre profil a été mis à jour.',
            'success',
            'Action réussie'
        ));

        $notification = $user->notifications()->firstOrFail();
        $presenter = NotificationPresenter::make($notification);

        $this->assertTrue($presenter->isAccount());
        $payload = $presenter->accountSheetPayload();

        $this->assertNotNull($payload);
        $this->assertSame('Action réussie', $payload['title']);
        $this->assertSame('Action', $payload['category']);
        $this->assertArrayHasKey('message', $payload);
        $this->assertArrayHasKey('rows', $payload);
        $this->assertArrayNotHasKey('amount', $payload);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Action réussie')
            ->assertSee('data-account-notif-open', false)
            ->assertSee('accountNotifDetailSheet', false);
    }

    public function test_other_notification_redirects_to_origin_and_marks_read(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $id = $this->seedContactNotification($user);
        $contactId = (int) ($user->notifications()->findOrFail($id)->data['contact_message_id'] ?? 0);

        $this->assertNull($user->notifications()->find($id)?->read_at);

        $this->actingAs($user)
            ->get(route('notifications.show', $id))
            ->assertRedirect(route('site-management.contacts.show', $contactId));

        $this->assertNotNull($user->notifications()->find($id)?->read_at);
    }

    public function test_other_and_announcement_expose_feed_origin_url(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $id = $this->seedContactNotification($user);
        $notification = $user->notifications()->findOrFail($id);
        $presenter = NotificationPresenter::make($notification);

        $this->assertSame('other', $presenter->category());
        $this->assertTrue($presenter->isOriginRedirectCategory());
        $this->assertSame(
            route('site-management.contacts.show', $notification->data['contact_message_id']),
            $presenter->feedOriginUrl()
        );
    }

    public function test_user_cannot_view_another_users_notification(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $id = $this->seedContactNotification($owner);

        $this->actingAs($other)
            ->get(route('notifications.show', $id))
            ->assertNotFound();
    }

    public function test_unread_filter_lists_unread_items(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->seedContactNotification($user);

        $this->actingAs($user)
            ->get(route('notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertSee('Nouveau message contact');
    }
}
