<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_order_invoice_uses_cashier_ticket_layout(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = User::factory()->create([
            'name' => 'Client Facture',
            'email' => 'client-facture@test.com',
        ]);

        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => $member->id,
            'order_number' => 'ADM-INV-001',
            'subtotal' => 100,
            'tax' => 16,
            'shipping' => 0,
            'discount' => 0,
            'total' => 116,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'pos',
            'metadata' => [],
        ]));

        $response = $this->actingAs($admin)->get(route('admin.orders.invoice', $order));

        $response->assertOk();
        $response->assertSee('SALANG GROUP SARL', false);
        $response->assertSee('ADM-INV-001', false);
        $response->assertSee('Client Facture', false);
        $response->assertSee(route('admin.orders.show', $order), false);
        $response->assertDontSee('Cette facture est générée automatiquement', false);
    }
}
