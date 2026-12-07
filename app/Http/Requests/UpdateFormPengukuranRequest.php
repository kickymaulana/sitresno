<?php

namespace App\Http\Requests;

use App\Models\FormPengukuran;
use App\Models\MeasurementConfiguration;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateFormPengukuranRequest extends StoreFormPengukuranRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('records.update') ?? false;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $formPengukuran = $this->formPengukuran();

        $rules['tanggalPengukuran'] = [
            'required',
            'date',
            Rule::unique('form_pengukurans', 'tanggal_pengukuran')
                ->where('customer_id', $this->input('customerId'))
                ->ignore($formPengukuran),
        ];

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['customerId', 'items', 'items.*.modelSizeId', 'items.*.actuals', 'items.*.actuals.*.configurationFieldId'])) {
                return;
            }

            foreach ($this->input('items') as $itemIndex => $item) {
                $configuration = MeasurementConfiguration::query()
                    ->where('customer_id', $this->integer('customerId'))
                    ->where('model_size_id', $item['modelSizeId'])
                    ->with('fields')
                    ->first();

                if ($configuration === null) {
                    $validator->errors()->add("items.$itemIndex.modelSizeId", 'Konfigurasi pengukuran untuk Customer dan Model/Size ini belum tersedia.');

                    continue;
                }

                $allowed = $configuration->fields->pluck('id')->sort()->values();
                $submitted = collect($item['actuals'])->pluck('configurationFieldId')->sort()->values();

                if ($submitted->duplicates()->isNotEmpty() || $submitted->all() !== $allowed->all()) {
                    $validator->errors()->add("items.$itemIndex.actuals", 'Field actual tidak sesuai dengan konfigurasi Customer dan Model/Size.');
                }
            }
        }];
    }

    private function formPengukuran(): ?FormPengukuran
    {
        $formPengukuran = $this->route('form_pengukuran');

        return $formPengukuran instanceof FormPengukuran ? $formPengukuran : null;
    }
}
