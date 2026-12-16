<script setup lang="ts">
import { statusLabels } from '~/shared/utils/format'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import { zones, propertyTypes } from '../data/options'
import type { PropertyInput } from '../types/property'
const form = defineModel<PropertyInput>({ required: true })
</script>

<template>
  <label>Nama<input v-model="form.name" name="name" required /></label>
  <label>Slug<input v-model="form.slug" name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
  <label
    >Zona waktu<SelectField
      v-model="form.timezone"
      :options="zones.map(([value, label]) => ({ value, label }))"
      placeholder="Pilih zona waktu"
      name="timezone"
      required
  /></label>
  <label>Kabupaten atau kota<input v-model="form.city" name="city" maxlength="100" /></label>
  <label>Provinsi<input v-model="form.province" name="province" maxlength="100" /></label>
  <label>Alamat<input v-model="form.address" name="address" /></label>
  <label>Kode pos<input v-model="form.postal_code" name="postal_code" /></label>
  <label>Check-in<input v-model="form.check_in_time" type="time" name="check_in_time" /></label>
  <label>Check-out<input v-model="form.check_out_time" type="time" name="check_out_time" /></label>
  <label>Kode<input v-model="form.code" name="code" required /></label>
  <label
    >Tipe<SelectField
      v-model="form.type"
      :options="propertyTypes.map((value) => ({ value, label: value.replace('_', ' ') }))"
      placeholder="Pilih tipe"
      name="type"
  /></label>
  <label
    >Status<SelectField
      v-model="form.status"
      :options="
        (['draft', 'active', 'inactive'] as const).map((value) => ({
          value,
          label: statusLabels[value] || value,
        }))
      "
      placeholder="Pilih status"
      name="status"
  /></label>
  <label>Email kontak<input v-model="form.email" name="email" type="email" /></label>
  <label>Telepon<input v-model="form.phone" name="phone" /></label>
  <label class="stretch"
    >Deskripsi<textarea v-model="form.description" name="description" rows="2" />
  </label>
</template>
