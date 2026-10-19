<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\District;
use App\Models\Province;
use Illuminate\Database\Seeder;

/**
 * Datos iniciales del ubigeo (códigos del INEI): los 25 departamentos del Perú y, completos, las provincias y
 * distritos de Lambayeque, que es donde opera la Municipalidad de José Leonardo Ortiz.
 * Para cargar otro departamento basta agregarlo a $lambayeque con el mismo formato (código => nombre).
 */
class UbigeoSeeder extends Seeder
{
    private const DEPARTMENTS = [
        '01' => 'Amazonas', '02' => 'Áncash', '03' => 'Apurímac', '04' => 'Arequipa', '05' => 'Ayacucho',
        '06' => 'Cajamarca', '07' => 'Callao', '08' => 'Cusco', '09' => 'Huancavelica', '10' => 'Huánuco',
        '11' => 'Ica', '12' => 'Junín', '13' => 'La Libertad', '14' => 'Lambayeque', '15' => 'Lima',
        '16' => 'Loreto', '17' => 'Madre de Dios', '18' => 'Moquegua', '19' => 'Pasco', '20' => 'Piura',
        '21' => 'Puno', '22' => 'San Martín', '23' => 'Tacna', '24' => 'Tumbes', '25' => 'Ucayali',
    ];

    /** Provincias de Lambayeque con sus distritos: código de provincia => [nombre, [código de distrito => nombre]]. */
    private const PROVINCES = [
        '14' => [
            '1401' => ['Chiclayo', [
                '140101' => 'Chiclayo', '140102' => 'Chongoyape', '140103' => 'Eten', '140104' => 'Eten Puerto',
                '140105' => 'José Leonardo Ortiz', '140106' => 'La Victoria', '140107' => 'Lagunas', '140108' => 'Monsefú',
                '140109' => 'Nueva Arica', '140110' => 'Oyotún', '140111' => 'Picsi', '140112' => 'Pimentel',
                '140113' => 'Reque', '140114' => 'Santa Rosa', '140115' => 'Saña', '140116' => 'Cayaltí',
                '140117' => 'Pátapo', '140118' => 'Pomalca', '140119' => 'Pucalá', '140120' => 'Tumán',
            ]],
            '1402' => ['Ferreñafe', [
                '140201' => 'Ferreñafe', '140202' => 'Cañaris', '140203' => 'Incahuasi',
                '140204' => 'Manuel Antonio Mesones Muro', '140205' => 'Pítipo', '140206' => 'Pueblo Nuevo',
            ]],
            '1403' => ['Lambayeque', [
                '140301' => 'Lambayeque', '140302' => 'Chóchope', '140303' => 'Íllimo', '140304' => 'Jayanca',
                '140305' => 'Mochumí', '140306' => 'Mórrope', '140307' => 'Motupe', '140308' => 'Olmos',
                '140309' => 'Pacora', '140310' => 'Salas', '140311' => 'San José', '140312' => 'Túcume',
            ]],
        ],
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $code => $name) {
            Department::updateOrCreate(['code' => $code], ['name' => $name]);
        }

        foreach (self::PROVINCES as $departmentCode => $provinces) {
            $department = Department::where('code', $departmentCode)->firstOrFail();

            foreach ($provinces as $provinceCode => [$provinceName, $districts]) {
                $province = Province::updateOrCreate(
                    ['code' => $provinceCode],
                    ['department_id' => $department->id, 'name' => $provinceName]
                );

                foreach ($districts as $districtCode => $districtName) {
                    District::updateOrCreate(['code' => $districtCode], ['province_id' => $province->id, 'name' => $districtName]);
                }
            }
        }
    }
}
