<?php

namespace RazorpayKit\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RazorpayKit\Facades\Razorpay;
use RazorpayKit\Models\Payment;
use RazorpayKit\Tax;

class ReceiptTest extends TestCase
{
    private function gst(array $extra = []): void
    {
        config(['razorpay.tax' => $extra + ['rate' => '18', 'inclusive' => true, 'code' => '999293', 'gstin' => '27AAAAA0000A1Z5', 'name' => 'Clay Studio LLP', 'address' => 'Pune']]);
    }

    private function paid(array $arguments = [], array $attempt = []): Payment
    {
        $payment = Razorpay::charge(...$arguments + ['paise' => 49900, 'description' => 'Workshop', 'prefill' => ['name' => '<b>Asha</b>']]);
        $this->attempts = [$this->attempt('captured', $attempt)];

        return $payment->sync();
    }

    public function test_gst_is_split_and_always_adds_up(): void
    {
        $local = ['rate' => 18.0, 'igst' => false];
        $this->assertSame(['taxable' => 42288, 'cgst' => 3806, 'sgst' => 3806, 'igst' => 0], Tax::split(49900, $local));
        $this->assertSame(['taxable' => 42288, 'cgst' => 0, 'sgst' => 0, 'igst' => 7612], Tax::split(49900, ['igst' => true] + $local));
        foreach ([0.0, 0.25, 3.0, 5.0, 18.0, 40.0] as $rate) {
            foreach ([100, 101, 9999, 49900, 12345678] as $paise) {
                $this->assertSame($paise, array_sum(Tax::split($paise, ['rate' => $rate, 'igst' => false])));
            }
        }
    }

    public function test_the_customers_state_decides_between_igst_and_cgst_sgst(): void
    {
        $this->gst();
        $this->assertFalse(Tax::details()['igst']);
        $this->assertFalse(Tax::details(['customer_state' => '27'])['igst']);
        $this->assertTrue(Tax::details(['customer_state' => '7'])['igst']);
        $this->assertTrue(Tax::details(['customer_gstin' => '29aaaaa0000a1z5'])['igst']);
        $this->assertSame(5.0, Tax::details(['rate' => 5])['rate']);
    }

    #[DataProvider('badTax')]
    public function test_bad_tax_input_is_refused(array $tax): void
    {
        $this->gst();
        $this->expectException(InvalidArgumentException::class);
        Tax::details($tax);
    }

    public static function badTax(): array
    {
        return [[['rate' => 'abc']], [['rate' => 101]], [['rate' => -1]], [['customer_gstin' => '27XYZ']], [['customer_state' => '99']]];
    }

    public function test_gst_can_be_added_on_top(): void
    {
        $this->gst(['inclusive' => false]);
        $this->assertSame(58882, Razorpay::charge(49900)->amount);
    }

    public function test_the_receipt_shows_gst_and_escapes_names(): void
    {
        $this->gst();
        $this->get($this->paid()->receiptUrl())->assertOk()
            ->assertSee(['Clay Studio LLP', 'GSTIN 27AAAAA0000A1Z5', 'Place of supply: Maharashtra (27)', 'HSN/SAC 999293', 'CGST 9%', '₹38.06', '₹422.88', '₹499.00', '<b>Asha</b>'])
            ->assertDontSee('<b>Asha</b>', false)->assertDontSee(['IGST', 'Refunds']);
    }

    public function test_the_receipt_lists_refunds_with_their_gst(): void
    {
        $this->gst();
        $payment = $this->paid(['tax' => ['customer_state' => '29']], ['amount_refunded' => 15050]);
        $this->refunds = [
            ['id' => 'rfnd_a', 'amount' => 5050, 'status' => 'processed', 'created_at' => 1],
            ['id' => 'rfnd_b', 'amount' => 10000, 'status' => 'processed', 'created_at' => 1],
            ['id' => 'rfnd_bad', 'amount' => 700, 'status' => 'failed', 'created_at' => 1],
        ];
        $this->get($payment->receiptUrl())->assertOk()
            ->assertSee(['IGST 18%', 'rfnd_a', '₹50.50', 'rfnd_b', '₹100.00', 'Total sent back', '₹150.50', '₹22.96', 'Paid after refunds', '₹348.50'])
            ->assertDontSee('rfnd_bad');
    }

    public function test_a_config_change_does_not_alter_old_receipts(): void
    {
        $this->gst();
        $payment = $this->paid();
        config(['razorpay.tax' => ['rate' => 5, 'gstin' => '29AAAAA0000A1Z5']]);
        $this->get($payment->receiptUrl())->assertSee(['CGST 9%', '27AAAAA0000A1Z5']);
    }

    public function test_without_gst_the_receipt_is_plain(): void
    {
        $this->get($this->paid()->receiptUrl())->assertOk()->assertSee('₹499.00')->assertDontSee(['GST', 'Taxable']);
    }

    public function test_the_receipt_needs_its_signed_link_and_a_payment(): void
    {
        $payment = $this->paid();
        $this->get("/razorpay/receipt/{$payment->id}")->assertForbidden();
        $this->get($payment->receiptUrl().'x')->assertForbidden();
        $this->get(Razorpay::charge(49900)->receiptUrl())->assertNotFound();
    }
}
