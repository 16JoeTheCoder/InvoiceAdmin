<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CreatePayment extends CreateRecord
{
    protected static string $resource = PaymentResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $invoice = Invoice::query()->findOrFail($data['invoice_id']);

        try {
            $payment = app(InvoiceService::class)->recordPayment($invoice, (string) $data['amount'], $data['payment_date'], $data['method'], $data['bank_ref'] ?? null);
        } catch (DomainException|InvalidArgumentException $e) {
            Notification::make()->title('Payment not recorded')->body($e->getMessage())->danger()->send();
            $this->halt();
        }

        if (filled($data['notes'] ?? null)) {
            $payment->update(['notes' => $data['notes']]);
        }
        if ($invoice->status === InvoiceStatus::Paid) {
            $this->dispatch('kairos:celebrate');
        }

        return $payment;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
