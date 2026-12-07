<script setup lang="ts">
import { computed, ref } from "vue"
import { Link, useForm } from "@inertiajs/vue3"
import { Copy, Plus, Save, Trash2 } from "@lucide/vue"
import CrudLayout from "@/components/CrudLayout.vue"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { Field, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import type { SelectOption } from "@/lib/crud"

interface ConfigurationField {
  id?: number
  parameterName: string
  pdfParameterName: string | null
  condition: string
  expectedValue: string | number | null
  description: string
  sortOrder: number
}

interface ConfigurationRecord {
  id: number
  areaId: number | null
  customerId: number
  modelSizeId: number
  fields: ConfigurationField[]
}

interface CopyableConfiguration {
  id: number
  customer: string
  modelSize: string
  fields: ConfigurationField[]
}

const props = defineProps<{
  measurementConfiguration?: ConfigurationRecord
  areas: SelectOption[]
  customers: SelectOption[]
  modelSizes: SelectOption[]
  measurementConditions: (SelectOption & { code: string })[]
  copyableConfigurations?: CopyableConfiguration[]
}>()

function newField(sortOrder: number): ConfigurationField {
  return { parameterName: "", pdfParameterName: "", condition: props.measurementConditions[0]?.code ?? "", expectedValue: "", description: "", sortOrder }
}

const form = useForm({
  areaId: props.measurementConfiguration?.areaId ?? null,
  customerId: props.measurementConfiguration?.customerId ?? null,
  modelSizeId: props.measurementConfiguration?.modelSizeId ?? null,
  fields: props.measurementConfiguration?.fields.map(field => ({ ...field, parameterName: field.parameterName ?? "", pdfParameterName: field.pdfParameterName ?? "", description: field.description ?? "" })) ?? [newField(1)],
})

const fieldSearch = ref("")
const conditionFilter = ref("all")
const saveSection = ref<HTMLElement | null>(null)
const orderedFieldIndexes = computed(() => form.fields
  .map((field, index) => ({ field, index }))
  .sort((left, right) => {
    const leftConditionOrder = props.measurementConditions.findIndex(condition => condition.code === left.field.condition)
    const rightConditionOrder = props.measurementConditions.findIndex(condition => condition.code === right.field.condition)

    return leftConditionOrder - rightConditionOrder || left.field.sortOrder - right.field.sortOrder || (left.field.id ?? left.index) - (right.field.id ?? right.index)
  })
  .map(({ index }) => index))
const visibleFieldIndexes = computed(() => new Set(orderedFieldIndexes.value.filter(index => {
  const field = form.fields[index]
  const matchesSearch = field.parameterName.toLocaleLowerCase().includes(fieldSearch.value.trim().toLocaleLowerCase())
  const matchesCondition = conditionFilter.value === "all" || field.condition === conditionFilter.value

  return matchesSearch && matchesCondition
})))

const selectedCopyId = ref<number | null>(null)
const selectedCopyFieldIds = ref<number[]>([])
const selectedCopyInsertAfter = ref<number>(form.fields.length - 1)
const selectedCopyConfiguration = computed(() => props.copyableConfigurations?.find(configuration => configuration.id === selectedCopyId.value))
const duplicateFieldPartners = computed(() => {
  const indexesByCombination = new Map<string, number[]>()

  form.fields.forEach((field, index) => {
    const parameterName = field.parameterName.trim().toLocaleLowerCase()

    if (!parameterName || !field.condition) {
      return
    }

    const combination = `${parameterName}|${field.condition}`
    indexesByCombination.set(combination, [...(indexesByCombination.get(combination) ?? []), index])
  })

  const partners = new Map<number, number[]>()

  indexesByCombination.forEach((indexes) => {
    if (indexes.length < 2) {
      return
    }

    indexes.forEach((index) => partners.set(index, indexes.filter(partnerIndex => partnerIndex !== index)))
  })

  return partners
})

function duplicateMessage(index: number): string | undefined {
  const partnerIndexes = duplicateFieldPartners.value.get(index)

  if (!partnerIndexes) {
    return undefined
  }

  return `Duplikat dengan ${partnerIndexes.map(partnerIndex => `Field ${partnerIndex + 1}`).join(", ")}.`
}

function normalizeSortOrders(): void {
  form.fields.forEach((field, index) => { field.sortOrder = index + 1 })
}

function copyFields(): void {
  const source = props.copyableConfigurations?.find(configuration => configuration.id === selectedCopyId.value)

  if (!source) {
    return
  }

  form.fields = source.fields.map(field => ({
    parameterName: field.parameterName,
    pdfParameterName: field.pdfParameterName ?? "",
    condition: field.condition,
    expectedValue: field.expectedValue,
    description: field.description ?? "",
    sortOrder: field.sortOrder,
  }))
  normalizeSortOrders()
  selectedCopyInsertAfter.value = form.fields.length - 1
}

function copySelectedFields(): void {
  const source = selectedCopyConfiguration.value

  if (!source || selectedCopyFieldIds.value.length === 0) {
    return
  }

  const copiedFields = source.fields
    .filter(field => field.id !== undefined && selectedCopyFieldIds.value.includes(field.id))
    .map(field => ({
      parameterName: field.parameterName,
      pdfParameterName: field.pdfParameterName ?? "",
      condition: field.condition,
      expectedValue: field.expectedValue,
      description: field.description ?? "",
      sortOrder: form.fields.length + 1,
    }))

  if (form.fields.length === 1 && !form.fields[0].parameterName) {
    form.fields = []
  }

  const insertIndex = selectedCopyInsertAfter.value + 1
  form.fields.splice(insertIndex, 0, ...copiedFields)
  normalizeSortOrders()
  selectedCopyFieldIds.value = []
  selectedCopyInsertAfter.value = form.fields.length - 1
}

function addField(afterIndex?: number): void {
  const insertIndex = afterIndex === undefined ? form.fields.length : afterIndex + 1
  const field = newField(insertIndex + 1)
  field.condition = afterIndex === undefined ? (conditionFilter.value === "all" ? field.condition : conditionFilter.value) : form.fields[afterIndex].condition
  fieldSearch.value = ""
  form.fields.splice(insertIndex, 0, field)
  normalizeSortOrders()
}

function removeField(index: number): void {
  form.fields.splice(index, 1)
  normalizeSortOrders()
}

function error(path: string): string | undefined {
  return form.errors[path]
}

function scrollToSave(): void {
  saveSection.value?.scrollIntoView({ behavior: "smooth", block: "center" })
}

function submit(): void {
  fieldSearch.value = ""
  conditionFilter.value = "all"

  if (props.measurementConfiguration) {
    form.put(route("measurement-configurations.update", props.measurementConfiguration.id))
    return
  }

  form.post(route("measurement-configurations.store"))
}
</script>

<template>
  <CrudLayout title="Konfigurasi Pengukuran" description="Atur field pengukuran untuk satu kombinasi Customer dan Model/Size.">
    <form class="flex flex-col gap-6" @submit.prevent="submit">
      <Button type="button" class="fixed right-6 bottom-6 z-50 shadow-lg" @click="scrollToSave">Ke Simpan</Button>
      <Card>
        <CardHeader>
          <CardTitle>Identitas Konfigurasi</CardTitle>
          <CardDescription>Satu kombinasi Customer dan Model/Size hanya dapat memiliki satu konfigurasi.</CardDescription>
        </CardHeader>
        <CardContent>
          <FieldGroup class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <Field :data-invalid="Boolean(form.errors.areaId)">
              <FieldLabel>Area</FieldLabel>
              <Select v-model="form.areaId">
                <SelectTrigger :aria-invalid="Boolean(form.errors.areaId)"><SelectValue placeholder="Tanpa Area" /></SelectTrigger>
                <SelectContent><SelectGroup><SelectItem :value="null">Tanpa Area</SelectItem><SelectItem v-for="area in areas" :key="area.id" :value="area.id">{{ area.name }}</SelectItem></SelectGroup></SelectContent>
              </Select>
              <FieldError :errors="[form.errors.areaId]" />
            </Field>
            <Field :data-invalid="Boolean(form.errors.customerId)">
              <FieldLabel>Customer</FieldLabel>
              <Select v-model="form.customerId">
                <SelectTrigger :aria-invalid="Boolean(form.errors.customerId)"><SelectValue placeholder="Pilih customer" /></SelectTrigger>
                <SelectContent><SelectGroup><SelectItem v-for="customer in customers" :key="customer.id" :value="customer.id">{{ customer.name }}</SelectItem></SelectGroup></SelectContent>
              </Select>
              <FieldError :errors="[form.errors.customerId]" />
            </Field>
            <Field :data-invalid="Boolean(form.errors.modelSizeId)">
              <FieldLabel>Model/Size</FieldLabel>
              <Select v-model="form.modelSizeId">
                <SelectTrigger :aria-invalid="Boolean(form.errors.modelSizeId)"><SelectValue placeholder="Pilih Model/Size" /></SelectTrigger>
                <SelectContent><SelectGroup><SelectItem v-for="modelSize in modelSizes" :key="modelSize.id" :value="modelSize.id">{{ modelSize.name }}</SelectItem></SelectGroup></SelectContent>
              </Select>
              <FieldError :errors="[form.errors.modelSizeId]" />
            </Field>
          </FieldGroup>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Field Pengukuran</CardTitle>
          <CardDescription>Ketik nama parameter sendiri. Parameter yang sama boleh digunakan kembali pada tahap berbeda.</CardDescription>
          <div v-if="!measurementConfiguration && copyableConfigurations?.length" class="flex flex-col gap-3 rounded-lg border bg-muted/30 p-4 sm:flex-row sm:items-end">
            <Field class="flex-1">
              <FieldLabel>Salin field dari konfigurasi lain</FieldLabel>
              <Select v-model="selectedCopyId">
                <SelectTrigger><SelectValue placeholder="Pilih konfigurasi sumber" /></SelectTrigger>
                <SelectContent><SelectGroup><SelectItem v-for="configuration in copyableConfigurations" :key="configuration.id" :value="configuration.id">{{ configuration.customer }} - {{ configuration.modelSize }} ({{ configuration.fields.length }} field)</SelectItem></SelectGroup></SelectContent>
              </Select>
            </Field>
            <Button type="button" variant="outline" :disabled="!selectedCopyId" @click="copyFields"><Copy data-icon="inline-start" />Salin semua field</Button>
          </div>
          <div v-if="selectedCopyConfiguration" class="flex flex-col gap-3 rounded-lg border bg-muted/30 p-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
              <Field class="flex-1">
                <FieldLabel>Posisi hasil salinan</FieldLabel>
                <Select v-model="selectedCopyInsertAfter">
                  <SelectTrigger><SelectValue /></SelectTrigger>
                  <SelectContent><SelectGroup><SelectItem :value="-1">Di awal daftar</SelectItem><SelectItem v-for="(field, index) in form.fields" :key="field.id ?? `insert-after-${index}`" :value="index">Setelah Field {{ index + 1 }}{{ field.parameterName ? `: ${field.parameterName}` : '' }}</SelectItem></SelectGroup></SelectContent>
                </Select>
              </Field>
              <Button type="button" variant="outline" size="sm" :disabled="selectedCopyFieldIds.length === 0" @click="copySelectedFields"><Copy data-icon="inline-start" />Salin yang dipilih</Button>
            </div>
            <p class="text-sm font-medium">Centang field yang ingin disalin</p>
            <label v-for="field in selectedCopyConfiguration.fields" :key="field.id" class="flex items-start gap-3 rounded-md border bg-background p-3 text-sm">
              <input v-model="selectedCopyFieldIds" type="checkbox" :value="field.id" class="mt-0.5 size-4 accent-primary" />
              <span><span class="font-medium">{{ field.parameterName }}</span><span class="ml-2 text-muted-foreground">{{ field.description || 'Tanpa keterangan' }} - {{ field.expectedValue ?? '-' }}</span></span>
            </label>
          </div>
        </CardHeader>
        <CardContent class="flex flex-col gap-5">
          <FieldError :errors="[form.errors.fields]" />
          <div class="flex flex-wrap items-end gap-3">
            <Field class="min-w-48 flex-1"><FieldLabel for="field-search">Cari parameter</FieldLabel><Input id="field-search" v-model="fieldSearch" type="search" placeholder="Ketik nama parameter" /></Field>
            <Field class="min-w-48"><FieldLabel for="condition-filter">Filter tahap</FieldLabel><Select v-model="conditionFilter"><SelectTrigger id="condition-filter"><SelectValue /></SelectTrigger><SelectContent><SelectGroup><SelectItem value="all">Semua tahap</SelectItem><SelectItem v-for="condition in measurementConditions" :key="condition.id" :value="condition.code">{{ condition.name }}</SelectItem></SelectGroup></SelectContent></Select></Field>
            <p class="text-sm text-muted-foreground" aria-live="polite">{{ visibleFieldIndexes.size }} dari {{ form.fields.length }} field</p>
          </div>
          <div class="overflow-x-auto rounded-lg border">
            <table class="w-full min-w-[1150px] border-collapse text-sm">
              <caption class="sr-only">Konfigurasi field pengukuran</caption>
              <thead class="sticky top-0 z-10 bg-muted"><tr class="border-b text-left"><th scope="col" class="w-20 p-2">Urutan</th><th scope="col" class="min-w-44 p-2">Parameter</th><th scope="col" class="min-w-44 p-2">Tahap</th><th scope="col" class="min-w-32 p-2">Nilai harapan</th><th scope="col" class="min-w-40 p-2">Nama PDF</th><th scope="col" class="min-w-40 p-2">Keterangan</th><th scope="col" class="p-2">Aksi</th></tr></thead>
              <tbody>
                <tr v-for="index in orderedFieldIndexes" v-show="visibleFieldIndexes.has(index)" :key="form.fields[index].id ?? `new-${index}`" class="border-b align-top last:border-0 hover:bg-muted/30" :class="duplicateMessage(index) ? 'bg-destructive/10' : undefined">
                  <td class="p-2"><Input v-model.number="form.fields[index].sortOrder" type="number" min="1" class="h-8 w-16" :aria-label="`Urutan Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.sortOrder`))" /><FieldError :errors="[error(`fields.${index}.sortOrder`)]" /></td>
                  <td class="p-2"><Input v-model="form.fields[index].parameterName" class="h-8" :aria-label="`Parameter Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.parameterName`) || duplicateMessage(index))" /><FieldError :errors="[error(`fields.${index}.parameterName`) ?? duplicateMessage(index)]" /></td>
                  <td class="p-2"><Select v-model="form.fields[index].condition"><SelectTrigger class="h-8 w-full" :aria-label="`Tahap Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.condition`) || duplicateMessage(index))"><SelectValue /></SelectTrigger><SelectContent><SelectGroup><SelectItem v-for="condition in measurementConditions" :key="condition.id" :value="condition.code">{{ condition.name }}</SelectItem></SelectGroup></SelectContent></Select><FieldError :errors="[error(`fields.${index}.condition`) ?? duplicateMessage(index)]" /></td>
                  <td class="p-2"><Input v-model="form.fields[index].expectedValue as string" type="text" class="h-8" :aria-label="`Nilai harapan Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.expectedValue`))" /><FieldError :errors="[error(`fields.${index}.expectedValue`)]" /></td>
                  <td class="p-2"><Input v-if="form.fields[index].condition === 'setelah_bakar'" v-model="form.fields[index].pdfParameterName as string" class="h-8" :aria-label="`Nama PDF Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.pdfParameterName`))" /><span v-else class="text-muted-foreground">—</span><FieldError :errors="[error(`fields.${index}.pdfParameterName`)]" /></td>
                  <td class="p-2"><Input v-model="form.fields[index].description" class="h-8" :aria-label="`Keterangan Field ${index + 1}`" :aria-invalid="Boolean(error(`fields.${index}.description`))" /><FieldError :errors="[error(`fields.${index}.description`)]" /></td>

                  <td class="p-2"><div class="flex gap-1"><Button type="button" variant="outline" size="sm" :aria-label="`Tambah setelah Field ${index + 1}`" :title="`Tambah setelah Field ${index + 1}`" @click="addField(index)"><Plus class="size-4" /></Button><Button type="button" variant="outline" size="sm" :disabled="form.fields.length === 1" :aria-label="`Hapus Field ${index + 1}`" :title="`Hapus Field ${index + 1}`" @click="removeField(index)"><Trash2 class="size-4" /></Button></div></td>
                </tr>
                <tr v-if="visibleFieldIndexes.size === 0"><td colspan="7" class="p-6 text-center text-muted-foreground">Tidak ada field sesuai pencarian atau filter.</td></tr>
              </tbody>
            </table>
          </div>
          <Button type="button" variant="outline" @click="addField()"><Plus data-icon="inline-start" />Tambah field</Button>
        </CardContent>
        <div ref="saveSection"><CardFooter class="sticky bottom-0 z-20 justify-end gap-3 border-t bg-background py-3">
          <Button variant="outline" as-child><Link :href="route('measurement-configurations.index')">Batal</Link></Button>
          <Button type="submit" :disabled="form.processing"><Save data-icon="inline-start" />{{ form.processing ? "Menyimpan..." : "Simpan konfigurasi" }}</Button>
        </CardFooter></div>
      </Card>
    </form>
  </CrudLayout>
</template>
