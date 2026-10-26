<?php

namespace Tests\Feature;

use App\Support\HolidaySource;
use App\Support\PeruHolidays;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** La lista de «Cargar feriados Perú»: sale del servicio en línea y, si falla, de la lista del sistema. */
class HolidaySourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ninguna prueba debe salir a internet: lo que no se simula falla.
        Http::preventStrayRequests();
        Log::spy();
    }

    /** Un feriado con la forma de la respuesta de Nager.Date. */
    private function item(string $date, string $name, array $overrides = []): array
    {
        return array_merge([
            'date' => $date, 'localName' => $name, 'name' => $name, 'countryCode' => 'PE', 'fixed' => false,
            'global' => true, 'counties' => null, 'launchYear' => null, 'types' => ['Public'],
        ], $overrides);
    }

    private function fake($response): void
    {
        Http::fake(['date.nager.at/*' => $response]);
    }

    public function test_it_uses_the_list_of_the_service_sorted_by_date(): void
    {
        $this->fake(Http::response([
            $this->item('2027-12-25', 'Navidad'),
            $this->item('2027-01-01', 'Año Nuevo'),
            $this->item('2027-03-28', 'Domingo Santo'),
        ]));

        $result = HolidaySource::forYear(2027);

        $this->assertSame(HolidaySource::API, $result['source']);
        $this->assertSame(['2027-01-01' => 'Año Nuevo', '2027-03-28' => 'Domingo Santo', '2027-12-25' => 'Navidad'], $result['holidays']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://date.nager.at/api/v3/PublicHolidays/2027/PE');
    }

    public function test_the_address_of_the_service_comes_from_the_configuration(): void
    {
        config(['services.holidays.url' => 'https://date.nager.at/otra/ruta/{year}/PE']);
        $this->fake(Http::response([$this->item('2028-05-01', 'Día del Trabajo')]));

        HolidaySource::forYear(2028);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://date.nager.at/otra/ruta/2028/PE');
    }

    public function test_only_national_official_holidays_of_that_year_are_kept(): void
    {
        $this->fake(Http::response([
            $this->item('2027-05-01', 'Día del Trabajo'),
            $this->item('2027-06-24', 'Fiesta regional', ['global' => false, 'counties' => ['PE-CUS']]),
            $this->item('2027-07-01', 'Día opcional', ['types' => ['Optional']]),
            $this->item('2026-12-25', 'Navidad del año anterior'),
            $this->item('2027-02-30', 'Fecha imposible'),
            $this->item('mañana', 'Fecha ilegible'),
            $this->item('2027-08-06', '   '),
            'no es un feriado',
            $this->item('2027-05-01', 'Repetido: se queda el primero'),
            ['date' => '2027-10-08', 'name' => 'Combate de Angamos'], // sin nombre local: se usa «name»
        ]));

        $this->assertSame(
            ['2027-05-01' => 'Día del Trabajo', '2027-10-08' => 'Combate de Angamos'],
            HolidaySource::forYear(2027)['holidays'],
        );
    }

    public function test_a_very_long_name_is_cut_to_what_the_table_admits(): void
    {
        $this->fake(Http::response([$this->item('2027-05-01', str_repeat('Feriado ', 40))]));

        $this->assertSame(150, mb_strlen(HolidaySource::forYear(2027)['holidays']['2027-05-01']));
    }

    public function test_it_falls_back_to_the_local_list_when_the_service_fails(): void
    {
        $this->fake(Http::response('Error', 500));

        $result = HolidaySource::forYear(2027);

        $this->assertSame(HolidaySource::LOCAL, $result['source']);
        $this->assertSame(PeruHolidays::forYear(2027), $result['holidays']);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_it_falls_back_to_the_local_list_when_there_is_no_connection(): void
    {
        $this->fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

        $result = HolidaySource::forYear(2027);

        $this->assertSame(HolidaySource::LOCAL, $result['source']);
        $this->assertCount(16, $result['holidays']);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_it_falls_back_when_the_answer_is_not_a_usable_list(): void
    {
        foreach ([
            Http::response('esto no es JSON', 200),
            Http::response(['error' => 'cuota agotada'], 200),
            Http::response([], 200),
            Http::response([$this->item('2020-01-01', 'De otro año')], 200),
        ] as $answer) {
            $this->fake($answer);

            $this->assertSame(HolidaySource::LOCAL, HolidaySource::forYear(2027)['source']);
        }
    }
}
