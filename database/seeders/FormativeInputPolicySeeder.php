<?php

namespace Database\Seeders;

use App\Services\Academic\FormativeInputComplianceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FormativeInputPolicySeeder extends Seeder
{
    public function run(): void
    {
        $years = DB::table('scolar_years')->select('id')->get();
        $service = app(FormativeInputComplianceService::class);

        foreach ($years as $year) {
            $service->ensurePolicyForYear((int) $year->id);
        }
    }
}
