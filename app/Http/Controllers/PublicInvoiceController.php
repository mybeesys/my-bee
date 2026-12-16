<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Setting;
use App\Services\InvoicePdfService;
use App\Services\InvoicePublicViewService;
use App\Services\InvoiceZatcaQrService;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicInvoiceController extends Controller
{
    public function show(string $uid): View
    {
        $invoice = $this->resolveInvoice($uid);
        $settings = $this->tenantSettings($invoice->tenant_id);
        $viewData = InvoicePublicViewService::instance()->build($invoice, $settings);

        return view('invoices.public', array_merge([
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
            'settings' => $settings,
            'companyName' => $viewData['companyName'] ?? ($settings['company.name'] ?? $invoice->tenant->name),
            'pdfUrl' => route('public.invoice.pdf', ['uid' => $invoice->uid]),
        ], $viewData));
    }

    public function pdf(string $uid): Response
    {
        $invoice = $this->resolveInvoice($uid);

        if (request()->filled('lang')) {
            app()->setLocale(request()->query('lang'));
        }

        return (new InvoicePdfService())->stream($invoice);
    }

    public function qr(string $uid): Response
    {
        $invoice = $this->resolveInvoice($uid);
        $settings = $this->tenantSettings($invoice->tenant_id);
        $companyName = trim((string) ($settings['company.name'] ?? '')) ?: (string) $invoice->tenant->name;
        $documentUrl = route('public.invoice.show', ['uid' => $invoice->uid]);
        $qrService = InvoiceZatcaQrService::instance();
        $qr = $qrService->buildInvoiceQr(
            $invoice,
            $invoice->tenant,
            $companyName,
            $settings,
            $documentUrl,
        );

        return $qrService->httpResponseFromPayload($qr['qrPayload']);
    }

    protected function resolveInvoice(string $uid): Invoice
    {
        return Invoice::query()
            ->where('uid', $uid)
            ->where('temp', false)
            ->with([
                'tenant.media',
                'customer.state',
                'customer.city',
                'customer.area',
                'supplier.state',
                'supplier.city',
                'supplier.area',
                'representative',
                'items.product',
                'items.productVariant',
                'items.extras',
                'items.taxProfile',
                'services.type',
                'additionalCosts.type',
            ])
            ->firstOrFail();
    }

    /**
     * @return array<string, string|null>
     */
    protected function tenantSettings(int $tenantId): array
    {
        return Setting::query()
            ->where('tenant_id', $tenantId)
            ->pluck('value', 'key')
            ->all();
    }
}
