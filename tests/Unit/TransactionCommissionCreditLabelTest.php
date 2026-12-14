<?php

namespace Tests\Unit;

use App\Models\Transaction;
use App\Support\CareerQualificationPrizes;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransactionCommissionCreditLabelTest extends TestCase
{
    #[Test]
    public function sponsor_is_in_member_wallet_bonus_types(): void
    {
        $types = CareerQualificationPrizes::walletBonusTypes();

        $this->assertArrayHasKey('sponsor', $types);
        $this->assertSame('Commission de parrainage', $types['sponsor']['label']);
    }

    #[Test]
    public function commission_type_label_uses_metadata_kind(): void
    {
        $sponsor = new Transaction([
            'type' => 'commission',
            'metadata' => ['type' => 'sponsor', 'commission_id' => 1],
        ]);
        $cashPos = new Transaction([
            'type' => 'commission',
            'metadata' => ['type' => 'cash_pos', 'commission_id' => 2],
        ]);

        $this->assertSame('Commission de parrainage', $sponsor->type_label);
        $this->assertSame('Profit POS', $cashPos->type_label);
    }
}
