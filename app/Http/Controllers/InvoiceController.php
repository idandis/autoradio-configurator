<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Invoices', [
            'invoices' => Invoice::query()->select('id', 'number', 'client_name', 'issued_on', 'order_reference', 'total_cents')
                ->orderByDesc('issued_on')->orderByDesc('id')->paginate(25),
        ]);
    }

    private function validatedInvoice(Request $request, bool $requireRequestId = true): array
    {
        $data = $request->validate([
            'request_id' => [$requireRequestId ? 'required' : 'sometimes', 'uuid'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'client_name' => ['required', 'string', 'max:150'],
            'order_reference' => ['nullable', 'string', 'max:150'],
            'details' => ['required', 'array:operation_date,quote,phone,email,tax_id,address,postal_code,city,province,country,destination,tax,rate,tax_note,vehicle,vehicle_image,items,shipping_cents'],
            'details.operation_date' => ['nullable', 'date_format:Y-m-d'],
            'details.quote' => ['nullable', 'string', 'max:150'],
            'details.phone' => ['nullable', 'string', 'max:100'],
            'details.email' => ['nullable', 'email', 'max:150'],
            'details.tax_id' => ['required', 'string', 'max:150'],
            'details.address' => ['required', 'string', 'max:150'],
            'details.postal_code' => ['required', 'string', 'max:150'],
            'details.city' => ['required', 'string', 'max:150'],
            'details.province' => ['required', 'string', 'max:150'],
            'details.country' => ['required', 'string', 'max:150'],
            'details.destination' => ['required', Rule::in(['canarias', 'outside'])],
            'details.tax' => ['required', Rule::in(['IGIC', 'IVA'])],
            'details.rate' => ['required', 'numeric', 'between:0,100'],
            'details.tax_note' => [Rule::requiredIf(fn () => (float) $request->input('details.rate') === 0.0), 'nullable', 'string', 'max:500'],
            'details.vehicle' => ['nullable', 'string', 'max:255'],
            'details.vehicle_image' => ['nullable', 'string', 'max:2048', 'regex:~^/(?![/\\\\])[^\\\\]*$~'],
            'details.shipping_cents' => ['required', 'integer', 'between:0,99999999'],
            'details.items' => ['required', 'array', 'max:200'],
            'details.items.*' => ['required', 'array:code,description,quantity,unit_cents'],
            'details.items.*.code' => ['nullable', 'string', 'max:255'],
            'details.items.*.description' => ['required', 'string', 'max:2000'],
            'details.items.*.quantity' => ['required', 'integer', 'between:1,9999'],
            'details.items.*.unit_cents' => ['required', 'integer', 'between:-99999999,99999999'],
        ]);

        $total = collect($data['details']['items'])->sum(fn ($item) => $item['quantity'] * $item['unit_cents']);
        if ($total < 0) {
            throw ValidationException::withMessages(['details.items' => 'El total de la factura no puede ser negativo.']);
        }

        return [...$data, 'total_cents' => $total, 'details' => [...$data['details'], 'issuer' => InvoiceDocument::ISSUER]];
    }

    public function preview(Request $request, InvoiceDocument $document): JsonResponse
    {
        $invoice = new Invoice([...$this->validatedInvoice($request), 'number' => 'Borrador']);

        return response()->json(['html' => $document->render($invoice, draft: true)]);
    }

    public function store(Request $request, InvoiceDocument $document): JsonResponse
    {
        $data = $this->validatedInvoice($request);
        $today = now('Europe/Rome');
        $invoice = DB::transaction(function () use ($data, $today) {
            $year = $today->year;
            DB::table('invoice_year_counters')->insertOrIgnore(['year' => $year, 'sequence' => 0]);
            $counter = DB::table('invoice_year_counters')->where('year', $year);
            $sequence = $counter->lockForUpdate()->first()->sequence;

            $existing = Invoice::where('request_id', $data['request_id'])->first();
            if ($existing) {
                return $existing;
            }

            $counter->increment('sequence');

            return Invoice::create([
                ...$data,
                'number' => sprintf('F%s-%03d', $today->format('Ymd'), $sequence + 1),
            ]);
        }, 5);

        return response()->json(['number' => $invoice->number, 'html' => $document->render($invoice)]);
    }

    public function show(Invoice $invoice, InvoiceDocument $document): \Illuminate\Http\Response
    {
        return response($document->render($invoice, standalone: true))
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(Invoice $invoice): Response
    {
        return Inertia::render('Invoices/Edit', [
            'invoice' => $invoice->only('id', 'number', 'issued_on', 'client_name', 'order_reference', 'total_cents', 'details'),
        ]);
    }

    public function update(Request $request, Invoice $invoice): \Illuminate\Http\RedirectResponse
    {
        $data = $this->validatedInvoice($request, false);
        unset($data['request_id']);
        $data['details']['issuer'] = $invoice->details['issuer'] ?? InvoiceDocument::ISSUER;
        $invoice->update($data);

        return to_route('customers.invoices.edit', $invoice)->with('success', 'Fattura aggiornata.');
    }

    public function destroy(Invoice $invoice): \Illuminate\Http\RedirectResponse
    {
        $invoice->delete();

        return to_route('customers.invoices.index');
    }
}
