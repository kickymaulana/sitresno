<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeasurementConfigurationRequest;
use App\Http\Requests\UpdateMeasurementConfigurationRequest;
use App\Models\Area;
use App\Models\Customer;
use App\Models\MeasurementCondition;
use App\Models\MeasurementConfiguration;
use App\Models\MeasurementConfigurationField;
use App\Models\ModelSize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MeasurementConfigurationController extends Controller
{
    public function index(): Response
    {
        $configurations = MeasurementConfiguration::query()
            ->with(['area', 'customer', 'modelSize'])
            ->withCount('fields')
            ->latest('id')
            ->get()
            ->map(fn (MeasurementConfiguration $configuration): array => [
                'id' => $configuration->id,
                'area' => $configuration->area?->name,
                'customer' => $configuration->customer->name,
                'modelSize' => $configuration->modelSize->displayName(),
                'fieldCount' => $configuration->fields_count,
            ]);

        return Inertia::render('MeasurementConfigurations/Index', ['measurementConfigurations' => $configurations]);
    }

    public function create(): Response
    {
        return Inertia::render('MeasurementConfigurations/Create', $this->options());
    }

    public function store(StoreMeasurementConfigurationRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $data = $request->validated();
            $configuration = MeasurementConfiguration::query()->create([
                'area_id' => $data['areaId'] ?? null,
                'customer_id' => $data['customerId'],
                'model_size_id' => $data['modelSizeId'],
                'is_active' => true,
            ]);
            $this->synchronizeFields($configuration, $data['fields']);
        });

        return to_route('measurement-configurations.index')->with('status', 'Konfigurasi pengukuran berhasil ditambahkan.');
    }

    public function edit(MeasurementConfiguration $measurementConfiguration): Response
    {
        $measurementConfiguration->load('fields');

        return Inertia::render('MeasurementConfigurations/Edit', $this->options() + [
            'measurementConfiguration' => $this->transform($measurementConfiguration),
        ]);
    }

    public function update(UpdateMeasurementConfigurationRequest $request, MeasurementConfiguration $measurementConfiguration): RedirectResponse
    {
        DB::transaction(function () use ($request, $measurementConfiguration): void {
            $data = $request->validated();
            $measurementConfiguration->update([
                'area_id' => $data['areaId'] ?? null,
                'customer_id' => $data['customerId'],
                'model_size_id' => $data['modelSizeId'],
                'is_active' => true,
            ]);
            $this->synchronizeFields($measurementConfiguration, $data['fields']);
        });

        return to_route('measurement-configurations.index')->with('status', 'Konfigurasi pengukuran berhasil diperbarui.');
    }

    public function destroy(MeasurementConfiguration $measurementConfiguration): RedirectResponse
    {
        $formIds = $measurementConfiguration->formPengukuranItems()
            ->distinct()
            ->orderBy('form_pengukuran_id')
            ->pluck('form_pengukuran_id');

        if ($formIds->isNotEmpty()) {
            $formNumbers = $formIds->map(fn (int $id): string => "#{$id}")->join(', ');

            return to_route('measurement-configurations.index')
                ->with('error', "Konfigurasi tidak dapat dihapus karena masih digunakan Form Pengukuran {$formNumbers}. Hapus form terkait atau ubah konfigurasi yang digunakan terlebih dahulu.");
        }

        $measurementConfiguration->delete();

        return to_route('measurement-configurations.index')->with('status', 'Konfigurasi pengukuran berhasil dihapus.');
    }

    private function synchronizeFields(MeasurementConfiguration $configuration, array $fields): void
    {
        $retainedIds = [];

        foreach ($fields as $field) {
            $attributes = [
                'parameter_name' => trim((string) $field['parameterName']),
                'condition' => $field['condition'],
                'pdf_parameter_name' => $field['pdfParameterName'] ?? null,
                'expected_value' => $field['expectedValue'] ?? null,
                'description' => $field['description'] ?? null,
                'sort_order' => $field['sortOrder'],
                'is_active' => true,
            ];
            $configurationField = isset($field['id'])
                ? $configuration->fields()->findOrFail($field['id'])
                : $configuration->fields()->make();
            $configurationField->fill($attributes)->save();
            $retainedIds[] = $configurationField->id;
        }

        $removedFields = $configuration->fields()->whereNotIn('id', $retainedIds)->get();

        foreach ($removedFields as $removedField) {
            $removedField->actuals()->delete();
            $removedField->delete();
        }
    }

    private function options(): array
    {
        return [
            'areas' => Area::query()->orderBy('name')->get()->map(fn (Area $area): array => [
                'id' => $area->id,
                'name' => $area->name,
            ]),
            'customers' => Customer::query()->orderBy('name')->get()->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
            ]),
            'modelSizes' => ModelSize::query()->orderByRaw('COALESCE(name, full_name, model)')->get()->map(fn (ModelSize $modelSize): array => [
                'id' => $modelSize->id,
                'name' => $modelSize->displayName(),
            ]),
            'measurementConditions' => MeasurementCondition::query()->where('is_active', true)->get()->sortBy(fn (MeasurementCondition $condition): array => [$condition->displayOrder(), $condition->sort_order, $condition->id])->values()->map(fn (MeasurementCondition $condition): array => [
                'id' => $condition->id,
                'code' => $condition->code,
                'name' => $condition->label,
            ]),
            'copyableConfigurations' => MeasurementConfiguration::query()
                ->with(['customer', 'modelSize', 'fields'])
                ->latest('id')
                ->get()
                ->map(fn (MeasurementConfiguration $configuration): array => [
                    'id' => $configuration->id,
                    'customer' => $configuration->customer->name,
                    'modelSize' => $configuration->modelSize->displayName(),
                    'fields' => $configuration->fields->sortBy(fn (MeasurementConfigurationField $field): array => $field->displayOrder())->values()->map(fn (MeasurementConfigurationField $field): array => [
                        'id' => $field->id,
                        'parameterName' => $field->parameter_name,
                        'pdfParameterName' => $field->pdf_parameter_name,
                        'condition' => $field->condition,
                        'expectedValue' => $field->expected_value,
                        'description' => $field->description,
                        'sortOrder' => $field->sort_order,
                    ])->values(),
                ])->values(),
        ];
    }

    private function transform(MeasurementConfiguration $configuration): array
    {
        return [
            'id' => $configuration->id,
            'areaId' => $configuration->area_id,
            'customerId' => $configuration->customer_id,
            'modelSizeId' => $configuration->model_size_id,
            'fields' => $configuration->fields->sortBy(fn (MeasurementConfigurationField $field): array => $field->displayOrder())->values()->map(fn (MeasurementConfigurationField $field): array => [
                'id' => $field->id,
                'parameterName' => $field->parameter_name,
                'pdfParameterName' => $field->pdf_parameter_name,
                'condition' => $field->condition,
                'expectedValue' => $field->expected_value,
                'description' => $field->description,
                'sortOrder' => $field->sort_order,
            ])->values(),
        ];
    }
}
