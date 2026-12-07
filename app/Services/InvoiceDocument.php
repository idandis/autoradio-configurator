<?php

namespace App\Services;

use App\Models\Invoice;
use Carbon\CarbonImmutable;

class InvoiceDocument
{
    public const ISSUER = [
        'name' => 'AUTORADIOCANARIO',
        'holder' => 'Paolo Longo',
        'tax_id' => 'Y9309149M',
        'address' => 'Avenida Mencey 49',
        'postal_code' => '35120',
        'city' => 'Mogán',
        'province' => 'Las Palmas',
        'country' => 'España',
        'email' => 'Info@AutoRadioCanario.com',
        'phone' => '+34 694 259 117',
    ];

    public function render(Invoice $invoice, bool $standalone = false, bool $draft = false): string
    {
        $details = $invoice->details;
        $issuer = $details['issuer'] ?? self::ISSUER;
        if ($issuer['address'] === 'Avenida Mencey 49, 35120 Mogán (Las Palmas)') {
            $issuer = [...self::ISSUER, ...$issuer, 'address' => self::ISSUER['address']];
        }
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $date = fn (string $value) => CarbonImmutable::parse($value)->format('d/m/Y');
        $paragraph = fn (?string $value) => $value ? '<p>'.e($value).'</p>' : '';
        $totalRow = fn ($label, $amount) => '<div class="total-row"><div>'.e($label).'</div><div class="amount">'.$money($amount).'</div></div>';
        $base = (int) round($invoice->total_cents / (1 + $details['rate'] / 100));
        $taxLabel = $details['tax'] === 'IVA' && (float) $details['rate'] === 0.0
            ? 'IVA no repercutido'
            : $details['tax'].' ('.$details['rate'].' %)';
        $rows = collect($details['items'])->map(fn ($item) => '<tr><td>'.e($item['description']).'</td><td class="center">'.e($item['quantity']).'</td><td class="money">'
            .$money($item['unit_cents']).'</td><td class="money">'.$money($item['unit_cents'] * $item['quantity']).'</td></tr>')->implode('');
        $address = fn (array $data) => collect([
            'address' => 'Domicilio fiscal',
            'postal_code' => 'Código postal',
            'city' => 'Ciudad / municipio',
            'province' => 'Provincia / isla',
            'country' => 'País',
        ])->map(fn ($label, $key) => isset($data[$key]) ? $paragraph($label.': '.$data[$key]) : '')->implode('');
        $vehicle = $details['vehicle'] ?? '';
        $image = $details['vehicle_image'] ?? null;
        $standardNote = 'El importe incluye el producto y los servicios de gestión, coordinación y asistencia prestados por AutoRadioCanario.';
        $taxNote = trim((string) ($details['tax_note'] ?? ''));
        $invoiceNotes = str_starts_with($taxNote, rtrim($standardNote, '.'))
            ? '<p>'.nl2br(e($taxNote)).'</p>'
            : $paragraph($standardNote).($taxNote !== '' ? '<p>'.nl2br(e($taxNote)).'</p>' : '');
        $values = [
            'locale' => 'es',
            'document_title' => 'Factura',
            'invoice_class' => 'invoice',
            'quote_title' => 'FACTURA',
            'number_label' => 'N.º',
            'reference' => e($invoice->number),
            'print_button' => 'Imprimir o guardar PDF',
            'logo_width' => '95px',
            'logo_height' => '68px',
            'logo_fit' => 'contain',
            'mobile_logo_width' => '70px',
            'mobile_logo_height' => '52px',
            'origin' => e(request()->getSchemeAndHttpHost()),
            'logo_path' => '/images/logo.png',
            'business_name' => e($issuer['name']),
            'invoice_references' => $paragraph($invoice->order_reference ? 'Pedido: '.$invoice->order_reference : null)
                .$paragraph(empty($details['quote']) ? null : 'Presupuesto: '.$details['quote']),
            'client_label' => 'Cliente',
            'client_name' => '<p>Nombre o razón social: <strong>'.e($invoice->client_name).'</strong></p>',
            'client_tax_details' => $paragraph('NIF / CIF: '.$details['tax_id']).$address($details),
            'client_phone' => $paragraph(empty($details['phone']) ? null : 'Teléfono: '.$details['phone']),
            'client_email' => $paragraph(empty($details['email']) ? null : 'Correo electrónico: '.$details['email']),
            'vehicle_label' => 'Vehículo',
            'vehicle' => e($vehicle ?: '—'),
            'vehicle_image' => $image ? '<div class="vehicle-band"><img src="'.e($image).'" alt="'.e($vehicle).'"></div>' : '',
            'issuer_heading' => '<h2>Emitido por: '.e($issuer['name']).'</h2>',
            'issuer_tax_details' => '<p class="fiscal-holder">Titular fiscal: '.e($issuer['holder']).'</p>'.$paragraph('NIF: '.$issuer['tax_id']),
            'issuer_address' => $address($issuer),
            'email' => 'Correo electrónico: '.e($issuer['email']),
            'phone' => 'Teléfono: '.e($issuer['phone']),
            'date_label' => 'Fecha',
            'date' => $date($invoice->issued_on),
            'operation_date' => empty($details['operation_date']) || $details['operation_date'] === $invoice->issued_on
                ? '' : '<p class="date"><strong>Fecha de operación:</strong> '.$date($details['operation_date']).'</p>',
            'description_label' => 'Descripción',
            'quantity_label' => 'Cant.',
            'unit_price_label' => 'Precio unit.',
            'amount_label' => 'Importe',
            'rows' => $rows,
            'invoice_notes' => '<section class="notes">'.$invoiceNotes.'</section>',
            'invoice_totals' => '<section class="totals">'.$totalRow('Base imponible', $base)
                .$totalRow($taxLabel, $invoice->total_cents - $base)
                .$totalRow('Total factura', $invoice->total_cents).'</section>',
            'footer_email' => e(strtoupper($issuer['email'])),
            'domain' => 'WWW.AUTORADIOCANARIO.COM',
        ];

        $template = file_get_contents(resource_path('quote/document.html'));
        if ($draft) {
            $template = preg_replace('~<div class="screen-actions">.*?</div>~s', '', $template, 1);
            $values['quote_title'] = 'BORRADOR DE FACTURA';
        } elseif ($standalone) {
            $editUrl = e(route('customers.invoices.edit', $invoice));
            $template = preg_replace('~<div class="screen-actions">.*?</div>~s', '<div class="screen-actions archive-actions"><button type="button" onclick="window.location.href=\''.$editUrl.'\'">Modifica PDF</button><button type="button" onclick="window.print()">{{print_button}}</button></div>', $template, 1);
        }

        return preg_replace_callback('/\{\{([a-z_]+)\}\}/', fn ($match) => $values[$match[1]] ?? '', $template);
    }
}
