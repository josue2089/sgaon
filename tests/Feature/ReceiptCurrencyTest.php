<?php

namespace Tests\Feature;

use App\Mail\PaymentReceiptMail;
use App\Models\Campus;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\ReceiptPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #637: el recibo muestra el monto pagado en la moneda del pago, igual en el PDF, la pantalla y el correo. */
class ReceiptCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private function receipt(string $currency, float $amount, ?float $original = null, ?float $rate = null): Receipt
    {
        $campus = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $student = Student::create(['campus_id' => $campus->id, 'first_name' => 'Ana', 'last_name' => 'Gil', 'status' => 'active']);
        $payment = Payment::create([
            'campus_id' => $campus->id,
            'student_id' => $student->id,
            'amount' => $amount,
            'original_amount' => $original ?? $amount,
            'exchange_rate' => $rate,
            'currency' => $currency,
            'paid_at' => '2026-12-09',
            'method' => 'Transferencia',
            'status' => 'confirmed',
        ]);

        return Receipt::create(['campus_id' => $campus->id, 'payment_id' => $payment->id, 'receipt_number' => 'R-00000001', 'issued_at' => '2026-12-09']);
    }

    /** @return array{pdf: string, screen: string, mail: string} */
    private function render(Receipt $receipt): array
    {
        $payment = $receipt->payment()->with('student')->first();
        $pdf = view('finance.receipt-pdf', [
            'receipt' => $receipt,
            'payment' => $payment,
            'allocations' => app(ReceiptPdfService::class)->allocationsFor($receipt),
            'logoDataUri' => null,
        ])->render();
        $master = User::factory()->create(['role' => 'admin', 'campus_id' => $receipt->campus_id, 'is_master' => true]);
        $screen = $this->actingAs($master)->get(route('finance.receipts.show', $receipt))->assertOk()->getContent();
        $mail = (new PaymentReceiptMail($payment))->render();

        return compact('pdf', 'screen', 'mail');
    }

    public function test_eur_payment_shows_euros_everywhere(): void
    {
        $views = $this->render($this->receipt('EUR', 100));

        foreach ($views as $where => $html) {
            $this->assertStringContainsString('100,00', $html, $where);
            $this->assertStringContainsString('€', $html, $where);
        }
        $this->assertStringNotContainsString('USD aplicado', $views['pdf']);
        $this->assertStringNotContainsString('$100,00', $views['pdf']);
    }

    public function test_usd_payment_is_unchanged(): void
    {
        $views = $this->render($this->receipt('USD', 40));

        $this->assertStringContainsString('$40,00', $views['pdf']);
        $this->assertStringContainsString('Monto pagado:', $views['pdf']);
    }

    public function test_ves_payment_shows_bolivares_rate_and_applied_amount(): void
    {
        $views = $this->render($this->receipt('VES', 10, 3500, 350));

        foreach (['pdf', 'mail'] as $where) {
            $this->assertMatchesRegularExpression('/Bs\.?\s?3\.500,00/u', $views[$where], $where);
            $this->assertStringContainsString('tasa', $views[$where], $where);
            $this->assertStringContainsString('$10,00', $views[$where], $where);
        }
    }
}
