<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { computed, onMounted, onBeforeUnmount, watch, ref } from "vue";

const props = defineProps({
  modelValue: [String, Number, Array],
  placeholder: String,
  label: String,
  searchData: {
    type: Object,
    default: () => ({}),
  },
  prependInnerIcon: {
    type: String,
    default: null,
  },
  variant: {
    type: String,
    default: null,
  },
  isCallApi: { type: Boolean, default: true },
  isOnMounted: { type: Boolean, default: false },
  isSelected: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  addBtnShow: { type: Boolean, default: true },
  errorMessages: { type: String, default: "" },
  clearable: { type: Boolean, default: true },
  multiple: { type: Boolean, default: false },
  chips: { type: Boolean, default: false },
  closableChips: { type: Boolean, default: false },
  width: { type: String, default: "100%" },
});

const isSearching = ref(false);

const emit = defineEmits(["update:modelValue"]);

const employees = ref([]);

const search = reactive({
  id: null,
  search_data: "",
  ...props.searchData,
});

const model = computed({
  get: () => props.modelValue,
  set: (val) => emit("update:modelValue", val),
});

const setSelectedIds = () => {
  if (props.modelValue == null || props.modelValue == []) {
    search.id = null;
    return;
  }
  search.id = Array.isArray(props.modelValue)
    ? props.modelValue
    : [props.modelValue];
};

const getEmployees = async () => {
  if (props.isCallApi) {
    const commonApi = new ApiCrud(search);
    return await commonApi
      .all("/employee/filter/employees")
      .then(({ data }) => {
        employees.value = data.data.map((e) => ({
          ...e,
          title:
            `${e.name || ""} ${e.number || ""} ${e.email || ""} ${e.employee_id || ""}`.trim(),
          name: `${e.name || ""} (${e.employee_id || ""})`.trim(),
        }));
        return data.data;
      });
  }
};

const searchData = debounce(async () => {
  try {
    await getEmployees();
  } finally {
    isSearching.value = false;
  }
}, 800);

watch(
  () => search.search_data,
  (val, oldVal) => {
    if (!val || val === oldVal) return;
    const employee = employees.value.find((acc) => acc.name === val);

    if (!employee) {
      isSearching.value = true;
      setSelectedIds();
      searchData();
    }
  },
);

const isFirstModelLoad = ref(true);
watch(
  () => props.modelValue,
  (val) => {
    setSelectedIds();
    const exists = employees.value.some((acc) => acc.id == val);
    if (!isFirstModelLoad.value || exists) return;

    if (val) {
      getEmployees();
      isFirstModelLoad.value = false;
    }
  },
  { immediate: true },
);
onMounted(async () => {
  if (props.modelValue) {
    setSelectedIds();
    getEmployees();
  }

  if (!props.modelValue && props.isOnMounted) {
    getEmployees().then((data) => {
      if (props.isSelected) {
        if (props.multiple) {
          search.search_data = null;
          model.value = [data[0]?.id];
        } else {
          model.value = data[0]?.id;
        }
      }
    });
  }
});

onBeforeUnmount(() => {
  search.search_data = "";
  search.id = null;
});

const customFilter = (value, query, item) => {
  if (!query) return true;
  return item.raw.title.toLowerCase().includes(query.toLowerCase());
};
</script>

<template>
  <div class="d-flex gap-4 align-end" v-if="!variant">
    <AppAutocomplete
      :width="props.width"
      v-model="model"
      v-model:search="search.search_data"
      :prepend-inner-icon="prependInnerIcon"
      :custom-filter="customFilter"
      :label="label"
      :items="employees"
      :clearable="clearable"
      :multiple="multiple"
      :chips="chips"
      :closable-chips="closableChips"
      item-title="name"
      item-value="id"
      :placeholder="placeholder"
      :error-messages="errorMessages"
      :disabled="disabled"
      :loading="isSearching"
    >
      <template #no-data>
        <VListItem>
          <VListItemTitle class="text-grey">
            <span v-if="isSearching"> Searching employees… </span>
            <span v-else-if="search.search_data">
              No matching employee found
            </span>
            <span v-else> Type to search employees </span>
          </VListItemTitle>
        </VListItem>
      </template>
      <template #item="{ props, item }">
        <VListItem
          v-bind="props"
          :prepend-avatar="item?.raw?.image"
          :title="item?.raw?.name"
          :subtitle="item?.raw?.email || item?.raw?.number"
        />
      </template>
    </AppAutocomplete>
  </div>
  <div v-else>
    <VAutocomplete
      variant="underlined"
      :width="props.width"
      v-model="model"
      v-model:search="search.search_data"
      :prepend-inner-icon="prependInnerIcon"
      :custom-filter="customFilter"
      :label="label"
      :items="employees"
      :clearable="clearable"
      :multiple="multiple"
      :chips="chips"
      :closable-chips="closableChips"
      item-title="name"
      item-value="id"
      :placeholder="placeholder"
      :error-messages="errorMessages"
      :disabled="disabled"
      :loading="isSearching"
    >
      <template #no-data>
        <VListItem>
          <VListItemTitle class="text-grey">
            <span v-if="isSearching"> Searching employees… </span>
            <span v-else-if="search.search_data">
              No matching employee found
            </span>
            <span v-else> Type to search employees </span>
          </VListItemTitle>
        </VListItem>
      </template>
      <template #item="{ props, item }">
        <VListItem
          v-bind="props"
          :prepend-avatar="item?.raw?.image"
          :title="item?.raw?.name"
          :subtitle="item?.raw?.email || item?.raw?.number"
        />
      </template>
    </VAutocomplete>
  </div>
</template>

<style scoped>
.v-input--density-comfortable {
  --v-input-padding-top: 0px;
}
</style>
