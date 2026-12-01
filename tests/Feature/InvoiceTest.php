<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_invoices_are_numbered_once_archived_and_reprintable(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->travelTo(Carbon::parse('2026-11-26 00:05:00', 'Europe/Rome'));
        $payload = [
            'request_id' => (string) Str::uuid(),
            'issued_on' => '2026-11-03',
            'client_name' => '<Cliente>',
            'order_reference' => '#123',
            'details' => [
                'tax_id' => 'B00000000',
                'email' => 'cliente@example.com',
                'address' => 'Calle Uno',
                'postal_code' => '28001',
                'city' => 'Madrid',
                'province' => 'Madrid',
                'country' => 'España',
                'destination' => 'outside',
                'tax' => 'IVA',
                'rate' => 21,
                'vehicle_image' => '/storage/vehicle.png',
                'shipping_cents' => 999,
                'items' => [
                    ['description' => 'Autorradio', 'quantity' => 1, 'unit_cents' => 20000],
                    ['description' => 'Envío', 'quantity' => 1, 'unit_cents' => 999],
                    ['description' => 'Descuento', 'quantity' => 1, 'unit_cents' => -2500],
                ],
            ],
        ];
        $preview = $this->postJson(route('customers.invoices.preview'), $payload)->assertOk();
        $this->assertStringContainsString('BORRADOR DE FACTURA', $preview->json('html'));
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseHas('invoice_year_counters', ['year' => 2026, 'sequence' => 1]);

        $payload['client_name'] = '<Cliente corregido>';
        $response = $this->postJson(route('customers.invoices.store'), $payload)
            ->assertOk()->assertJsonPath('number', 'F20261126-002');
        $this->assertStringContainsString('&lt;Cliente corregido&gt;', $response->json('html'));
        $this->postJson(route('customers.invoices.store'), $payload)
            ->assertOk()->assertJsonPath('number', 'F20261126-002');
        $this->assertDatabaseCount('invoices', 1);
        $invoice = Invoice::sole();
        $this->assertSame(18499, $invoice->total_cents);

        $this->get(route('customers.invoices.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Invoices')->where('invoices.data.0.number', $invoice->number));
        $this->get(route('customers.invoices.show', $invoice))
            ->assertOk()->assertSee('184,99 €')->assertSee('Imprimir o guardar PDF')
            ->assertSee('Código postal: 28001')->assertSee('Ciudad / municipio: Madrid')
            ->assertSee('Correo electrónico: cliente@example.com')->assertSee('Domicilio fiscal: Avenida Mencey 49')
            ->assertSee('Código postal: 35120')->assertSee('Provincia / isla: Las Palmas');

        $this->travelTo(Carbon::parse('2026-11-27 00:05:00', 'Europe/Rome'));
        $this->postJson(route('customers.invoices.store'), [...$payload, 'request_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('number', 'F20261127-003');

        $this->travelTo(Carbon::parse('2027-01-01 00:05:00', 'Europe/Rome'));
        $this->postJson(route('customers.invoices.store'), [...$payload, 'request_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('number', 'F20270101-001');

        $this->postJson(route('customers.invoices.store'), $payload)
            ->assertOk()->assertJsonPath('number', 'F20261126-002');
    }

    public function test_invoice_endpoints_return_json_for_authentication_and_validation_errors(): void
    {
        foreach (['preview', 'store'] as $action) {
            $this->postJson(route('customers.invoices.'.$action), [])->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach (['preview', 'store'] as $action) {
            $this->postJson(route('customers.invoices.'.$action), [])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['issued_on', 'client_name', 'details']);
        }
    }

    public function test_non_admin_cannot_access_the_invoice_archive(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get(route('customers.invoices.index'))->assertForbidden();
        $this->postJson(route('customers.invoices.store'), [])->assertForbidden();
    }

    public function test_only_admin_can_delete_an_invoice(): void
    {
        $invoice = Invoice::create([
            'number' => 'F20261126-001',
            'request_id' => (string) Str::uuid(),
            'client_name' => 'Cliente',
            'issued_on' => '2026-11-26',
            'total_cents' => 10000,
            'details' => [],
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->delete(route('customers.invoices.destroy', $invoice))->assertForbidden();
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->delete(route('customers.invoices.destroy', $invoice))
            ->assertRedirect(route('customers.invoices.index'));
        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
        $this->get(route('customers.invoices.show', $invoice))->assertNotFound();
    }

    public function test_admin_can_edit_invoice_and_reprint_updated_pdf(): void
    {
        $invoice = Invoice::create([
            'number' => 'F20261126-001',
            'request_id' => (string) Str::uuid(),
            'client_name' => 'Cliente',
            'issued_on' => '2026-11-26',
            'total_cents' => 10000,
            'details' => [
                'tax_id' => 'B00000000', 'address' => 'Calle Uno', 'postal_code' => '28001',
                'city' => 'Madrid', 'province' => 'Madrid', 'country' => 'España',
                'destination' => 'outside', 'tax' => 'IVA', 'rate' => 21,
                'shipping_cents' => 0,
                'items' => [['code' => 'RADIO', 'description' => 'Autorradio', 'quantity' => 1, 'unit_cents' => 10000]],
            ],
        ]);
        $payload = [
            'issued_on' => '2026-11-27',
            'client_name' => 'Cliente corregido',
            'order_reference' => '#456',
            'details' => [
                ...$invoice->details,
                'tax_note' => "El importe incluye el producto y los servicios de gestión, coordinación y asistencia prestados por AutoRadioCanario\n\nRégimen fiscal: comerciante minorista. Operación exenta de IGIC.",
                'items' => [['code' => 'RADIO', 'description' => 'Pantalla Android', 'quantity' => 2, 'unit_cents' => 7500]],
            ],
        ];

        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get(route('customers.invoices.edit', $invoice))->assertForbidden();
        $this->put(route('customers.invoices.update', $invoice), $payload)->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('customers.invoices.edit', $invoice))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Invoices/Edit')->where('invoice.number', $invoice->number)->etc());
        $this->put(route('customers.invoices.update', $invoice), $payload)
            ->assertRedirect(route('customers.invoices.edit', $invoice));

        $invoice->refresh();
        $this->assertSame('F20261126-001', $invoice->number);
        $this->assertSame('Cliente corregido', $invoice->client_name);
        $this->assertSame(15000, $invoice->total_cents);
        $html = $this->get(route('customers.invoices.show', $invoice))
            ->assertOk()->assertSee('Pantalla Android')->assertSee('150,00 €')
            ->assertSee('Modifica PDF')->assertSee('27/11/2026')->getContent();
        $this->assertSame(1, substr_count($html, 'El importe incluye el producto y los servicios de gestión, coordinación y asistencia prestados por AutoRadioCanario'));
        $this->assertStringContainsString("AutoRadioCanario<br />\n<br />\nRégimen fiscal", $html);
    }
}
