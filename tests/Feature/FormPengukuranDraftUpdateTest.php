<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Customer;
use App\Models\FormPengukuran;
use App\Models\FormPengukuranItem;
use App\Models\MasterMould;
use App\Models\MeasurementActual;
use App\Models\MeasurementCondition;
use App\Models\MeasurementConfiguration;
use App\Models\MeasurementConfigurationField;
use App\Models\ModelSize;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormPengukuranDraftUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_update_uses_latest_configuration_fields(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->where('nik', 'D260065')->firstOrFail();
        $condition = MeasurementCondition::factory()->create([
            'code' => 'sebelum_cuci',
            'label' => 'Sebelum Cuci',
            'is_active' => true,
        ]);
        $latestCondition = MeasurementCondition::factory()->create([
            'code' => 'setelah_bakar',
            'label' => 'Setelah Bakar',
            'is_active' => true,
        ]);
        $area = Area::factory()->create();
        $masterMould = MasterMould::factory()->create();
        $customer = Customer::factory()->create();
        $modelSize = ModelSize::factory()->create();
        $configuration = MeasurementConfiguration::factory()->create([
            'customer_id' => $customer,
            'model_size_id' => $modelSize,
            'is_active' => true,
        ]);
        $retainedField = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'L',
            'condition' => $condition->code,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $removedField = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'Field Lama',
            'condition' => $condition->code,
            'sort_order' => 2,
            'is_active' => false,
        ]);
        $retainedField->update([
            'parameter_name' => 'L Terbaru',
            'condition' => $latestCondition->code,
            'expected_value' => '25',
            'description' => 'Deskripsi terbaru',
            'sort_order' => 2,
        ]);
        $newField = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'Field Baru',
            'condition' => $latestCondition->code,
            'expected_value' => '30',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $formPengukuran = FormPengukuran::factory()->create([
            'area_id' => $area,
            'master_mould_id' => $masterMould,
            'model_size_id' => $modelSize,
            'customer_id' => $customer,
            'tanggal_pengukuran' => '2026-11-11',
            'status' => 'draft',
        ]);
        $item = FormPengukuranItem::factory()->create([
            'form_pengukuran_id' => $formPengukuran,
            'model_size_id' => $modelSize,
            'measurement_configuration_id' => $configuration,
            'model_size_name' => $modelSize->displayName(),
            'sort_order' => 1,
        ]);
        MeasurementActual::factory()->create([
            'form_pengukuran_item_id' => $item,
            'measurement_configuration_field_id' => $retainedField,
            'condition' => $condition->code,
            'parameter_label' => $retainedField->parameter_name,
            'parameter_sort_order' => 1,
            'actual' => null,
        ]);
        $removedActual = MeasurementActual::factory()->create([
            'form_pengukuran_item_id' => $item,
            'measurement_configuration_field_id' => $removedField,
            'condition' => $condition->code,
            'parameter_label' => $removedField->parameter_name,
            'parameter_sort_order' => 2,
        ]);
        $removedActual->delete();
        $removedField->delete();

        foreach (['show', 'edit'] as $action) {
            $projectionResponse = $this->actingAs($user)->get(route("form-pengukurans.{$action}", $formPengukuran));
            $projectedActuals = $projectionResponse->inertiaProps('formPengukuran.items.0.actuals');

            $projectionResponse->assertOk();
            $this->assertSame([$newField->id, $retainedField->id], array_column($projectedActuals, 'configurationFieldId'));
            $this->assertSame(['Field Baru', 'L Terbaru'], array_column($projectedActuals, 'label'));
            $this->assertSame([null, null], array_column($projectedActuals, 'actual'));
        }

        $printResponse = $this->actingAs($user)->get(route('form-pengukurans.print', $formPengukuran));
        $printResponse->assertOk()->assertSeeText('L Terbaru')->assertSeeText('Field Baru')->assertDontSeeText('Field Lama');

        $response = $this->actingAs($user)->put(route('form-pengukurans.update', $formPengukuran), [
            'areaId' => $area->id,
            'masterMouldId' => $masterMould->id,
            'customerId' => $customer->id,
            'hariKe' => '1',
            'mesin' => 'MC-01',
            'tanggalOutputSample' => null,
            'tanggalPengukuran' => '2026-11-11',
            'tanggalNaikMould' => null,
            'dibuatOleh' => 'Inspector',
            'diperiksaOleh' => null,
            'status' => 'draft',
            'items' => [[
                'modelSizeId' => $modelSize->id,
                'remarks' => null,
                'actuals' => [
                    ['configurationFieldId' => $retainedField->id, 'actual' => 24],
                    ['configurationFieldId' => $newField->id, 'actual' => null],
                ],
            ]],
        ]);

        $response->assertRedirect(route('form-pengukurans.show', $formPengukuran));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('measurement_actuals', [
            'form_pengukuran_item_id' => $item->id,
            'measurement_configuration_field_id' => $retainedField->id,
            'condition' => 'setelah_bakar',
            'specification' => 25,
            'actual' => 24,
            'parameter_label' => 'L Terbaru',
            'parameter_description' => 'Deskripsi terbaru',
            'parameter_sort_order' => 2,
        ]);
        $this->assertDatabaseHas('measurement_actuals', [
            'form_pengukuran_item_id' => $item->id,
            'measurement_configuration_field_id' => $newField->id,
        ]);
        $this->assertDatabaseMissing('measurement_actuals', ['id' => $removedActual->id]);
    }

    public function test_configuration_and_form_views_follow_condition_order_then_field_sort_order(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->where('nik', 'D260065')->firstOrFail();
        $area = Area::factory()->create();
        $masterMould = MasterMould::factory()->create();
        $customer = Customer::factory()->create();
        $modelSize = ModelSize::factory()->create();
        $beforeWash = MeasurementCondition::factory()->create(['code' => 'sebelum_cuci', 'label' => 'Sebelum Cuci', 'sort_order' => 20]);
        $afterWash = MeasurementCondition::factory()->create(['code' => 'sesudah_cuci', 'label' => 'Sesudah Cuci', 'sort_order' => 10]);
        $afterBake = MeasurementCondition::factory()->create(['code' => 'setelah_bakar', 'label' => 'Setelah Bakar', 'sort_order' => 10]);
        $configuration = MeasurementConfiguration::factory()->create([
            'customer_id' => $customer,
            'model_size_id' => $modelSize,
        ]);
        $fieldDefinitions = [
            ['parameter_name' => 'B Sebelum', 'condition' => $beforeWash->code, 'sort_order' => 2],
            ['parameter_name' => 'A Sesudah', 'condition' => $afterWash->code, 'sort_order' => 2],
            ['parameter_name' => 'A Sebelum', 'condition' => $beforeWash->code, 'sort_order' => 1],
            ['parameter_name' => 'A Bakar', 'condition' => $afterBake->code, 'sort_order' => 1],
        ];
        $fields = collect($fieldDefinitions)->map(fn (array $attributes) => MeasurementConfigurationField::factory()->create([
            ...$attributes,
            'measurement_configuration_id' => $configuration->id,
        ]));
        $formPengukuran = FormPengukuran::factory()->create([
            'area_id' => $area,
            'master_mould_id' => $masterMould,
            'model_size_id' => $modelSize,
            'customer_id' => $customer,
            'tanggal_pengukuran' => '2026-11-25',
            'status' => 'disetujui',
        ]);
        $item = FormPengukuranItem::factory()->create([
            'form_pengukuran_id' => $formPengukuran,
            'model_size_id' => $modelSize,
            'measurement_configuration_id' => $configuration,
            'model_size_name' => $modelSize->displayName(),
        ]);

        foreach ($fields as $field) {
            MeasurementActual::factory()->create([
                'form_pengukuran_item_id' => $item,
                'measurement_configuration_field_id' => $field->id,
                'condition' => $field->condition,
                'parameter_label' => $field->parameter_name,
                'parameter_sort_order' => $field->sort_order,
            ]);
        }

        $expectedOrder = ['A Sebelum', 'B Sebelum', 'A Sesudah', 'A Bakar'];
        $configurationResponse = $this->actingAs($user)->get(route('measurement-configurations.edit', $configuration));
        $configurationResponse->assertOk();
        $this->assertSame($expectedOrder, array_column($configurationResponse->inertiaProps('measurementConfiguration.fields'), 'parameterName'));

        $detailResponse = $this->actingAs($user)->get(route('form-pengukurans.show', $formPengukuran));
        $detailResponse->assertOk();
        $this->assertSame($expectedOrder, array_column($detailResponse->inertiaProps('formPengukuran.items.0.actuals'), 'label'));

        $printResponse = $this->actingAs($user)->get(route('form-pengukurans.print', $formPengukuran));
        $printResponse->assertOk();
        $content = $printResponse->getContent();
        $this->assertLessThan(strpos($content, 'Setelah Bakar'), strpos($content, 'Sesudah Cuci'));
        $this->assertLessThan(strpos($content, 'Sesudah Cuci'), strpos($content, 'Sebelum Cuci'));
    }

    public function test_approved_form_uses_latest_configuration_for_show_edit_print_and_update(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->where('nik', 'D260065')->firstOrFail();
        $beforeWash = MeasurementCondition::factory()->create(['code' => 'sebelum_cuci', 'label' => 'Sebelum Cuci', 'is_active' => true]);
        $afterBake = MeasurementCondition::factory()->create(['code' => 'setelah_bakar', 'label' => 'Setelah Bakar', 'is_active' => true]);
        $area = Area::factory()->create();
        $masterMould = MasterMould::factory()->create();
        $customer = Customer::factory()->create();
        $modelSize = ModelSize::factory()->create();
        $configuration = MeasurementConfiguration::factory()->create([
            'customer_id' => $customer,
            'model_size_id' => $modelSize,
        ]);
        $movedField = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'Nama Lama',
            'condition' => $beforeWash->code,
            'expected_value' => '10',
            'description' => 'Deskripsi lama',
            'sort_order' => 2,
        ]);
        $removedField = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'Dihapus',
            'condition' => $beforeWash->code,
            'sort_order' => 1,
        ]);
        $formPengukuran = FormPengukuran::factory()->create([
            'area_id' => $area,
            'master_mould_id' => $masterMould,
            'model_size_id' => $modelSize,
            'customer_id' => $customer,
            'tanggal_pengukuran' => '2026-11-13',
            'status' => 'disetujui',
        ]);
        $item = FormPengukuranItem::factory()->create([
            'form_pengukuran_id' => $formPengukuran,
            'model_size_id' => $modelSize,
            'measurement_configuration_id' => $configuration,
            'model_size_name' => $modelSize->displayName(),
        ]);
        $movedActual = MeasurementActual::factory()->create([
            'form_pengukuran_item_id' => $item,
            'measurement_configuration_field_id' => $movedField,
            'condition' => $beforeWash->code,
            'specification' => '10',
            'actual' => '11',
            'parameter_label' => 'Nama Lama',
            'parameter_description' => 'Deskripsi lama',
            'parameter_sort_order' => 2,
        ]);
        $removedActual = MeasurementActual::factory()->create([
            'form_pengukuran_item_id' => $item,
            'measurement_configuration_field_id' => $removedField,
            'condition' => $beforeWash->code,
            'actual' => '99',
            'parameter_label' => 'Dihapus',
            'parameter_sort_order' => 1,
        ]);

        $configurationResponse = $this->actingAs($user)->put(route('measurement-configurations.update', $configuration), [
            'customerId' => $customer->id,
            'modelSizeId' => $modelSize->id,
            'fields' => [
                [
                    'id' => $movedField->id,
                    'parameterName' => 'Nama Terbaru',
                    'condition' => $afterBake->code,
                    'expectedValue' => '25',
                    'description' => 'Deskripsi terbaru',
                    'sortOrder' => 1,
                ],
                [
                    'parameterName' => 'Field Baru',
                    'condition' => $afterBake->code,
                    'expectedValue' => '30',
                    'description' => 'Baru',
                    'sortOrder' => 2,
                ],
            ],
        ]);
        $newField = $configuration->fields()->where('parameter_name', 'Field Baru')->firstOrFail();

        $configurationResponse->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('measurement_actuals', ['id' => $removedActual->id]);
        $this->assertDatabaseHas('measurement_actuals', ['id' => $movedActual->id, 'actual' => 11]);
        $this->assertDatabaseHas('form_pengukurans', ['id' => $formPengukuran->id, 'status' => 'disetujui']);

        foreach (['show', 'edit'] as $action) {
            $response = $this->actingAs($user)->get(route("form-pengukurans.{$action}", $formPengukuran));
            $actuals = $response->inertiaProps('formPengukuran.items.0.actuals');

            $response->assertOk();
            $this->assertSame([$movedField->id, $newField->id], array_column($actuals, 'configurationFieldId'));
            $this->assertSame(['Nama Terbaru', 'Field Baru'], array_column($actuals, 'label'));
            $this->assertSame(['setelah_bakar', 'setelah_bakar'], array_column($actuals, 'condition'));
            $this->assertSame(['25', '30'], array_column($actuals, 'specification'));
            $this->assertSame(['11.000', null], array_column($actuals, 'actual'));
        }

        $printResponse = $this->actingAs($user)->get(route('form-pengukurans.print', $formPengukuran));
        $printResponse->assertOk()->assertSeeText('Nama Terbaru')->assertSeeText('Field Baru')->assertDontSeeText('Dihapus');

        $updateResponse = $this->actingAs($user)->put(route('form-pengukurans.update', $formPengukuran), [
            'areaId' => $area->id,
            'masterMouldId' => $masterMould->id,
            'customerId' => $customer->id,
            'tanggalPengukuran' => '2026-11-13',
            'status' => 'disetujui',
            'items' => [[
                'modelSizeId' => $modelSize->id,
                'remarks' => null,
                'actuals' => [
                    ['configurationFieldId' => $movedField->id, 'actual' => 12],
                    ['configurationFieldId' => $newField->id, 'actual' => null],
                ],
            ]],
        ]);

        $updateResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('measurement_actuals', [
            'id' => $movedActual->id,
            'measurement_configuration_field_id' => $movedField->id,
            'condition' => 'setelah_bakar',
            'specification' => 25,
            'actual' => 12,
            'parameter_label' => 'Nama Terbaru',
            'parameter_description' => 'Deskripsi terbaru',
            'parameter_sort_order' => 1,
        ]);
        $this->assertDatabaseHas('measurement_actuals', [
            'measurement_configuration_field_id' => $newField->id,
            'actual' => null,
            'parameter_label' => 'Field Baru',
        ]);
        $this->assertDatabaseHas('form_pengukurans', ['id' => $formPengukuran->id, 'status' => 'disetujui']);
    }

    public function test_configuration_and_fields_with_legacy_inactive_flags_can_be_used(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->where('nik', 'D260065')->firstOrFail();
        $condition = MeasurementCondition::factory()->create(['code' => 'sebelum_cuci']);
        $area = Area::factory()->create();
        $masterMould = MasterMould::factory()->create();
        $customer = Customer::factory()->create();
        $modelSize = ModelSize::factory()->create();
        $configuration = MeasurementConfiguration::factory()->create([
            'customer_id' => $customer,
            'model_size_id' => $modelSize,
            'is_active' => false,
        ]);
        $field = MeasurementConfigurationField::factory()->create([
            'measurement_configuration_id' => $configuration,
            'parameter_name' => 'L',
            'condition' => $condition->code,
            'sort_order' => 1,
            'is_active' => false,
        ]);

        $response = $this->actingAs($user)->post(route('form-pengukurans.store'), [
            'areaId' => $area->id,
            'masterMouldId' => $masterMould->id,
            'customerId' => $customer->id,
            'tanggalPengukuran' => '2026-11-12',
            'status' => 'draft',
            'items' => [[
                'modelSizeId' => $modelSize->id,
                'remarks' => null,
                'actuals' => [[
                    'configurationFieldId' => $field->id,
                    'actual' => 24,
                ]],
            ]],
        ]);

        $formPengukuran = FormPengukuran::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('form-pengukurans.show', $formPengukuran));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('form_pengukuran_items', [
            'form_pengukuran_id' => $formPengukuran->id,
            'measurement_configuration_id' => $configuration->id,
        ]);
        $this->assertDatabaseHas('measurement_actuals', [
            'measurement_configuration_field_id' => $field->id,
            'actual' => 24,
            'parameter_label' => 'L',
        ]);
    }
}
