<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eén meting (per minuut) van de energiemeter; measured_at en gas_at zijn UTC. */
class EnergyReading extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'energy_meter_id', 'measured_at', 'local_date', 'power_w', 'import_kwh', 'export_kwh', 'gas_m3', 'gas_at',
    ];

    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'power_w'     => 'integer',
            'import_kwh'  => 'float',
            'export_kwh'  => 'float',
            'gas_m3'      => 'float',
            'gas_at'      => 'datetime',
        ];
    }
}
