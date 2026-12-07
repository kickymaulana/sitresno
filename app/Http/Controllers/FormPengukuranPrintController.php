<?php

namespace App\Http\Controllers;

use App\Models\FormPengukuran;
use App\Models\MeasurementCondition;
use Illuminate\Contracts\View\View;

class FormPengukuranPrintController extends Controller
{
    public function __invoke(FormPengukuran $formPengukuran): View
    {
        $formPengukuran->load([
            'area',
            'masterMould',
            'customer',
            'items.actuals',
            'items.measurementConfiguration.fields',
        ]);

        $measurementConditions = MeasurementCondition::query()
            ->get(['code', 'label', 'sort_order'])
            ->sortBy(fn (MeasurementCondition $condition): array => [$condition->displayOrder(), $condition->sort_order, $condition->id])
            ->values();

        return view('form-pengukurans.print', [
            'formPengukuran' => $formPengukuran,
            'measurementConditions' => $measurementConditions,
        ]);
    }
}
