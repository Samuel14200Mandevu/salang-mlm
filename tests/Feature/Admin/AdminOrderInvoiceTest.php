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
        $response->assertSee('Code membre', false);
    }

    public function test_admin_adhesion_invoice_shows_sponsor_coordinates(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $sponsor = User::factory()->create([
            'name' => 'Parrain Adhesion',
            'email' => 'parrain-adhesion@test.com',
            'phone' => '+243900111222',
            'address' => 'Avenue du Lac 12',
            'city' => 'Goma',
            'country' => 'RDC',
            'sponsor_id' => 'SL-PARRAIN-01',
            'user_type' => 'member',
        ]);

        $member = User::factory()->create([
            'name' => 'Nouveau Membre',
            'email' => 'nouveau-membre@test.com',
            'sponsor_id' => 'SL-MEMBRE-01',
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
        ]);

        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => $member->id,
            'order_number' => 'ADM-ADH-001',
            'subtotal' => 30,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 30,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'membership',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $sponsor->id,
            ],
        ]));

        $response = $this->actingAs($admin)->get(route('admin.orders.invoice', $order));

        $response->assertOk();
        $response->assertSee('Code membre', false);
        $response->assertSee('SL-MEMBRE-01', false);
        $response->assertSee('Code parrain', false);
        $response->assertSee('SL-PARRAIN-01', false);
        $response->assertSee('Parrain Adhesion', false);
        $response->assertSee('parrain-adhesion@test.com', false);
        $response->assertSee('+243900111222', false);
        $response->assertSee('Avenue du Lac 12', false);
        $response->assertSee('Goma', false);
    }
}
