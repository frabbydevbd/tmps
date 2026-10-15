<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import {
  reactive,
  ref,
  computed,
  watch,
  onMounted,
  onBeforeUnmount,
} from "vue";

// ---------------- Props ----------------
const props = defineProps({
  modelValue: [String, Number, Array],
  apiUrl: { type: String, required: true },
  placeholder: String,
  label: String,
  searchData: { type: Object, default: () => ({}) },
  isCallApi: { type: Boolean, default: true },
  minSearchLength: { type: Number, default: 1 },
  itemTitle: { type: String, default: "title" }, // field to display
  itemValue: { type: String, default: "id" }, // value field
  itemMapper: { type: Function, required: false }, // (item) => ({ ...item, title: item.name || item.title || item.id, raw: item, })
  disabled: { type: Boolean, default: false },
  multiple: { type: Boolean, default: false },
  clearable: { type: Boolean, default: true },
  chips: { type: Boolean, default: false },
  closableChips: { type: Boolean, default: false },
  width: { type: String, default: "100%" },
  isOnMounted: { type: Boolean, default: false },
  isSelected: { type: Boolean, default: false },
});

const emit = defineEmits(["update:modelValue"]);

const search = reactive({
  id: null,
  search_data: "",
  ...props.searchData,
});

const items = ref([]);
const isSearching = ref(false);

const model = computed({
  get: () => props.modelValue,
  set: (val) => emit("update:modelValue", val),
});

const setSelectedIds = () => {
  if (!props.modelValue || props.modelValue.length == 0) {
    search.id = null;
    return;
  }
  search.id = Array.isArray(props.modelValue)
    ? props.modelValue
    : [props.modelValue];
};

const getItems = async () => {
  if (!props.apiUrl) return;

  if (props.isCallApi) {
    const api = new ApiCrud(search);
    const { data } = await api.all(props.apiUrl);
    items.value = (
      props.itemMapper ? data.data.map(props.itemMapper) : data.data
    ).map((item) => {
      if (!item.searchText) {
        item.searchText = Object.values(item)
          .map((v) => (v != null ? String(v) : ""))
          .join(" ")
          .toLowerCase();
      }
      return item;
    });
    return data.data;
  }
};

const searchData = debounce(async () => {
  try {
    await getItems();
  } finally {
    isSearching.value = false;
  }
}, 600);

watch(
  () => search.search_data,
  (val, oldVal) => {
    if (!val || val === oldVal) return;

    if (!val || val.length < props.minSearchLength) {
      items.value = [];
      return;
    }
    const itemData = items.value.find((itme) => itme[props.itemTitle] === val);
    if (!itemData) {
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
    const exists = items.value.some((i) => i[props.itemValue] == val);
    if (!isFirstModelLoad.value || exists) return;

    if (val) {
      getItems();
      isFirstModelLoad.value = false;
    }
  },
  { immediate: true },
);

onMounted(async () => {
  if (props.modelValue) {
    setSelectedIds();
    getItems();
  }

  if (!props.modelValue && props.isOnMounted) {
    getItems().then((data) => {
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
  return item.raw?.searchText.includes(query.toLowerCase());
};
</script>

<template>
  <div class="d-flex gap-4 align-end">
    <AppAutocomplete
      v-model="model"
      v-model:search="search.search_data"
      :items="items"
      :custom-filter="customFilter"
      :item-title="itemTitle"
      :item-value="itemValue"
      :label="label"
      :placeholder="placeholder"
      :disabled="disabled"
      :multiple="multiple"
      :clearable="clearable"
      :chips="chips"
      :closable-chips="closableChips"
      :width="width"
      :loading="isSearching"
    >
      <template #no-data>
        <VListItem>
          <VListItemTitle class="text-grey">
            <span v-if="isSearching"> Searching… </span>
            <span v-else-if="search.search_data"> No matching data found </span>
            <span v-else> Type to search </span>
          </VListItemTitle>
        </VListItem>
      </template>
      <slot name="item" />
    </AppAutocomplete>
  </div>
</template>
