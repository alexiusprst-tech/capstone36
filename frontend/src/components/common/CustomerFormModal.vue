<template>
  <Teleport to="body">
  <div
    v-if="show"
    ref="dialogElement"
    role="dialog"
    aria-modal="true"
    aria-label="Tambah Customer"
    tabindex="-1"
    class="ui-scope fixed inset-0 z-50 overflow-y-auto bg-slate-950/30 backdrop-blur-xs flex items-center justify-center p-3 sm:p-6"
    @click.self="$emit('close')"
  >
    <div
      class="ui-dialog-panel bg-white rounded-xl border border-slate-200 w-full max-w-6xl max-h-[calc(100dvh-2rem)] overflow-y-auto my-auto"
    >
      <!-- MODAL HEADER (SESUAI GAMBAR) -->
      <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-white">
        <div class="flex items-center gap-2 text-slate-800">
          <UserPlus class="w-5 h-5 text-slate-700" />
          <h2 class="text-base font-semibold text-slate-900 tracking-tight">Tambah Customer</h2>
        </div>
        <button
          type="button"
          class="ui-icon-btn ui-btn-ghost"
          title="Tutup"
          aria-label="Tutup dialog tambah customer"
          @click="$emit('close')"
        >
          <X class="w-5 h-5" />
        </button>
      </div>

      <!-- MODAL BODY: 3-COLUMN FLAT DIVIDED GRID (NO CARDS IN MODAL) -->
      <form class="p-6 space-y-5" @submit.prevent="handleSubmit">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 md:gap-0 md:divide-x md:divide-slate-200 items-start">
          
          <!-- KOLOM 1: IDENTITAS CUSTOMER -->
          <div class="md:pr-5 space-y-3.5">
            <div class="pb-2.5 border-b border-slate-100 flex items-center gap-2">
              <User class="w-4 h-4 text-slate-600" />
              <h3 class="font-semibold text-slate-800 text-xs sm:text-sm">Identitas Customer</h3>
            </div>
            
            <div class="space-y-3.5">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-name">
                  Nama Customer <span class="text-rose-500">*</span>
                </label>
                <input id="quick-customer-name"
                  ref="namaInput"
                  v-model="form.name"
                  type="text"
                  required
                  placeholder="Contoh: SMAN 9 JAKARTA"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                  @input="onNameInput"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-orgFullName">Nama Organisasi Lengkap</label>
                <input id="quick-customer-orgFullName"
                  v-model="form.orgFullName" @input="identitySync.edit('orgFullName')"
                  type="text"
                  placeholder="Contoh: SMA Negeri 9 Jakarta"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-orgShortName">Nama Organisasi Singkat</label>
                <input id="quick-customer-orgShortName"
                  v-model="form.orgShortName" @input="identitySync.edit('orgShortName')"
                  type="text"
                  placeholder="Contoh: SMAN 9"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-address">
                  Alamat <span class="text-rose-500">*</span>
                </label>
                <textarea id="quick-customer-address"
                  v-model="form.address"
                  rows="3"
                  required
                  placeholder="Alamat lengkap instansi..."
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 resize-y"
                  @input="syncLetterheadAddress"
                ></textarea>
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-letterheadAddress">Alamat Kop Surat</label>
                <textarea id="quick-customer-letterheadAddress"
                  v-model="form.letterheadAddress" @input="identitySync.edit('letterheadAddress')"
                  rows="3"
                  placeholder="Alamat resmi untuk kop surat..."
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 resize-y"
                ></textarea>
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-npwp">NPWP</label>
                <input id="quick-customer-npwp"
                  v-model="form.npwp"
                  type="text"
                  placeholder="01.234.567.8-001.000"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 font-mono"
                />
              </div>
            </div>
          </div>

          <!-- KOLOM 2: WILAYAH -->
          <div class="md:px-5 space-y-3.5 pt-4 md:pt-0 border-t md:border-t-0 border-slate-200">
            <div class="pb-2.5 border-b border-slate-100 flex items-center gap-2">
              <MapPin class="w-4 h-4 text-slate-600" />
              <h3 class="font-semibold text-slate-800 text-xs sm:text-sm">Wilayah</h3>
            </div>

            <div class="space-y-3.5">
              <div>
                <label for="quick-customer-province" class="block text-xs font-semibold text-slate-700 mb-1">
                  Provinsi <span class="text-rose-500">*</span>
                </label>
                <input
                  id="quick-customer-province"
                  v-model="form.province"
                  list="quick-province-options"
                  type="text"
                  required
                  placeholder="DKI JAKARTA"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 font-medium focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                  @change="onProvinceChange"
                />
                <datalist id="quick-province-options">
                  <option value="DKI JAKARTA" />
                  <option value="JAWA BARAT" />
                  <option value="BANTEN" />
                </datalist>
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-city">
                  Kota <span class="text-rose-500">*</span>
                </label>
                <select v-if="isDkiProvince" id="quick-customer-city"
                  v-model="form.city"
                  required
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                  @change="onCityChange"
                >
                  <option value="" disabled>Pilih kota</option>
                  <option v-for="c in cityOptions" :key="c" :value="c">{{ c }}</option>
                </select>
                <input v-else id="quick-customer-city"
                  v-model="form.city"
                  type="text"
                  required
                  placeholder="Contoh: KOTA BOGOR"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                  @input="form.letterheadCity = form.city"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-district">
                  Kecamatan <span class="text-rose-500">*</span>
                </label>
                <select v-if="isDkiProvince" id="quick-customer-district"
                  v-model="form.district"
                  required
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                  @change="onDistrictChange"
                >
                  <option value="" disabled>Pilih kecamatan</option>
                  <option v-for="d in districtOptions" :key="d" :value="d">{{ d }}</option>
                </select>
                <input v-else id="quick-customer-district"
                  v-model="form.district"
                  type="text"
                  required
                  placeholder="Contoh: Tanah Sareal"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-subdistrict">
                  Kelurahan <span class="text-rose-500">*</span>
                </label>
                <select v-if="isDkiProvince" id="quick-customer-subdistrict"
                  v-model="form.subdistrict"
                  required
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                  @change="onSubdistrictChange"
                >
                  <option value="" disabled>Pilih kelurahan</option>
                  <option v-for="sd in subdistrictOptions" :key="sd" :value="sd">{{ sd }}</option>
                </select>
                <input v-else id="quick-customer-subdistrict"
                  v-model="form.subdistrict"
                  type="text"
                  required
                  placeholder="Contoh: Kedungbadak"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-postalCode">
                  Kode Pos <span class="text-rose-500">*</span>
                </label>
                <input id="quick-customer-postalCode"
                  v-model="form.postalCode"
                  type="text"
                  required
                  placeholder="Auto generate dari kelurahan"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 bg-slate-100 text-slate-800 font-mono font-semibold focus:outline-hidden"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-letterheadCity">Kota Kop Surat</label>
                <input id="quick-customer-letterheadCity"
                  v-model="form.letterheadCity"
                  type="text"
                  placeholder="Contoh: Jakarta Timur"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>
            </div>
          </div>

          <!-- KOLOM 3: KONTAK -->
          <div class="md:pl-5 space-y-3.5 pt-4 md:pt-0 border-t md:border-t-0 border-slate-200">
            <div class="pb-2.5 border-b border-slate-100 flex items-center gap-2">
              <Phone class="w-4 h-4 text-slate-600" />
              <h3 class="font-semibold text-slate-800 text-xs sm:text-sm">Kontak</h3>
            </div>

            <div class="space-y-3.5">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-contactPerson">
                  PIC / Kontak <span class="text-rose-500">*</span>
                </label>
                <input id="quick-customer-contactPerson"
                  v-model="form.contactPerson"
                  type="text"
                  required
                  placeholder="Contoh: Bpk. Supri / Bu Nis Kepsek"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-phone">
                  No HP <span class="text-rose-500">*</span>
                </label>
                <input id="quick-customer-phone"
                  v-model="form.phone"
                  type="text"
                  required
                  placeholder="Contoh: 081316673264"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 font-mono"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-orgPhone">Telepon Organisasi</label>
                <input id="quick-customer-orgPhone"
                  v-model="form.orgPhone"
                  type="text"
                  placeholder="Contoh: 021-8091234"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 font-mono"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-fax">Faksimile</label>
                <input id="quick-customer-fax"
                  v-model="form.fax"
                  type="text"
                  placeholder="Contoh: 021-8091235"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800 font-mono"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-website">Website</label>
                <input id="quick-customer-website"
                  v-model="form.website"
                  type="text"
                  placeholder="https://sman9jkt.sch.id"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1" for="quick-customer-email">Email</label>
                <input id="quick-customer-email"
                  v-model="form.email"
                  type="email"
                  placeholder="info@sman9jkt.sch.id"
                  class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/30 focus:border-alpharo-600 text-slate-800"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- ACTION BUTTONS: BATAL & SIMPAN -->
        <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="$emit('close')"
          >
            Batal
          </button>
          
          <button
            type="submit" :disabled="saving"
            class="ui-btn ui-btn-primary"
          >
            <CheckSquare class="w-4 h-4" />
            <span>Simpan</span>
          </button>
        </div>
      </form>
    </div>
  </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import { useDialog } from '../../composables/useDialog';
import { UserPlus, User, MapPin, Phone, X, CheckSquare } from 'lucide-vue-next';
import { storeActions } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import { customerIdentitySync } from '../../services/customerIdentity';
import { orderError } from '../../services/orderWorkflow';
import { expandSchoolName } from '../../services/customerProfile';
import { KOTA_OPTIONS, getKecamatanList, getKelurahanList, getPostalCode } from '../../data/wilayahDki';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  initialData: {
    type: Object,
    default: () => ({}),
  },
});

const emit = defineEmits(['close', 'saved']);
const dialogElement = ref(null);
useDialog(dialogElement, () => props.show, () => emit('close'));
const toast = useToast();
const namaInput = ref(null);

const form = ref({
  name: '',
  orgFullName: '',
  orgShortName: '',
  address: '',
  npwp: '',
  province: 'DKI JAKARTA',
  city: 'JAKARTA TIMUR',
  district: 'Makasar',
  subdistrict: 'Kebon Pala',
  postalCode: '13650',
  letterheadAddress: '',
  letterheadCity: 'Jakarta Timur',
  contactPerson: '',
  phone: '',
  orgPhone: '',
  fax: '',
  website: '',
  email: '',
  status: 'Aktif',
});

watch(
  () => props.show,
  (val) => {
    if (val) {
      if (props.initialData && Object.keys(props.initialData).length > 0) {
        form.value = { ...form.value, ...props.initialData };
        identitySync.reset(props.initialData);
      } else {
        resetForm();
      }
      nextTick(() => {
        namaInput.value?.focus();
      });
    }
  }
);

const resetForm = () => {
  identitySync.reset();
  form.value = {
    name: '',
    orgFullName: '',
    orgShortName: '',
    address: '',
    npwp: '',
    province: 'DKI JAKARTA',
    city: 'JAKARTA TIMUR',
    district: 'Makasar',
    subdistrict: 'Kebon Pala',
    postalCode: '13650',
    letterheadAddress: '',
    letterheadCity: 'Jakarta Timur',
    contactPerson: '',
    phone: '',
    orgPhone: '',
    fax: '',
    website: '',
    email: '',
    status: 'Aktif',
  };
};

const identitySync = customerIdentitySync(form, expandSchoolName);
const onNameInput = identitySync.nameChanged;
const syncLetterheadAddress = identitySync.addressChanged;

// Location options (DKI Jakarta Seeder + non-DKI preservation)
const isDkiProvince = computed(() => {
  const prov = String(form.value.province || 'DKI JAKARTA').trim().toUpperCase();
  return prov === '' || prov === 'DKI JAKARTA' || prov === 'DAERAH KHUSUS IBUKOTA JAKARTA';
});

const onProvinceChange = () => {
  if (isDkiProvince.value && !KOTA_OPTIONS.includes(form.value.city)) {
    form.value.city = KOTA_OPTIONS[0] || 'JAKARTA TIMUR';
    onCityChange();
  }
};

const cityOptions = computed(() => {
  const curr = String(form.value.city || '').trim();
  return curr && !KOTA_OPTIONS.includes(curr) ? [...KOTA_OPTIONS, curr] : KOTA_OPTIONS;
});

const districtOptions = computed(() => {
  const base = getKecamatanList(form.value.city);
  const curr = String(form.value.district || '').trim();
  return curr && !base.includes(curr) ? [...base, curr] : base;
});

const subdistrictOptions = computed(() => {
  const base = getKelurahanList(form.value.city, form.value.district);
  const curr = String(form.value.subdistrict || '').trim();
  return curr && !base.includes(curr) ? [...base, curr] : base;
});

const onCityChange = () => {
  form.value.district = districtOptions.value[0] || 'Makasar';
  form.value.letterheadCity = form.value.city;
  onDistrictChange();
};

const onDistrictChange = () => {
  form.value.subdistrict = subdistrictOptions.value[0] || 'Kebon Pala';
  onSubdistrictChange();
};

const onSubdistrictChange = () => {
  form.value.postalCode = getPostalCode(form.value.subdistrict);
};

const saving = ref(false);
const handleSubmit = async () => {
  if (saving.value) return;
  if (!form.value.name.trim()) {
    toast.error('Nama Customer wajib diisi.');
    return;
  }
  if (!form.value.contactPerson.trim()) {
    toast.error('Contact Person wajib diisi.');
    return;
  }
  if (!form.value.phone.trim()) {
    toast.error('Nomor HP wajib diisi.');
    return;
  }

  form.value.orgFullName ||= expandSchoolName(form.value.name);

  saving.value = true;
  try {
  const newClient = await storeActions.addClient({
    ...form.value,
  });

  toast.success(`Customer ${newClient.name} (${newClient.code}) berhasil disimpan!`);
  emit('saved', newClient);
  emit('close');
  } catch (error) { toast.error(orderError(error)); } finally { saving.value = false; }
};
</script>
