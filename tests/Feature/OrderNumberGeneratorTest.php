<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderNumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_short_sequential_unique_codes(): void
    {
        $user = User::factory()->create();
        $this->assertSame('C10001', OrderNumberGenerator::generate());

        $this->order($user, 'C10002');
        $this->assertSame('C10003', OrderNumberGenerator::generate());

        $this->order($user, 'POS-20261231-ABC123');
        $this->assertSame('C10003', OrderNumberGenerator::generate());
    }

    private function order(User $user, string $number): void
    {
        Order::withoutEvents(fn () => Order::create([
            'user_id' => $user->id,
            'order_number' => $number,
            'subtotal' => 100,
            'total' => 100,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'pos',
        ]));
    }
}
