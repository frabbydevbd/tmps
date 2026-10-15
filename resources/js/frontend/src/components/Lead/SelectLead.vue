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
  type: {
    type: String,
    default: null,
  },
  isCallApi: { type: Boolean, default: true },
  isOnMounted: { type: Boolean, default: false },
  isSearch: { type: Boolean, default: true },
  isSelected: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  addBtnShow: { type: Boolean, default: true },
  errorMessages: { type: String, default: "" },
  clearable: { type: Boolean, default: true },
  multiple: { type: Boolean, default: false },
  chips: { type: Boolean, default: false },
  closableChips: { type: Boolean, default: false },
  width: { type: String, default: "100%" },
  contact: { type: String, default: null },
});

const isLoading = ref(false);
const emit = defineEmits(["update:modelValue", "payload"]);
const leadContacts = ref([]);

const search = reactive({
  lead_id: null,
  search_data: "",
  ...props.searchData,
});

const model = computed({
  get: () => props.modelValue,
  set: (val) => {
    if (val === null || val === undefined) {
      emit("update:modelValue", null);
      emit("payload", {});
      return;
    }

    const isNumber =
      typeof val === "string" && /^\+?\d+$/.test(val.replace("mValue_", ""));
    const isEmail = typeof val == "string" && val?.includes("@");
    const isLead = typeof val == "number";

    const payload = {
      value: typeof val === "string" ? val.replace("mValue_", "") : val,
      type: isNumber ? "number" : isEmail ? "email" : isLead ? "lead" : "name",
      isCustom: typeof val === "string",
    };

    emit("payload", payload);
    emit("update:modelValue", val);
  },
});

const setSelectedIds = () => {
  if (props.modelValue == null || props.modelValue == []) {
    search.lead_id = null;
    return;
  }
  search.lead_id = Array.isArray(props.modelValue)
    ? props.modelValue
    : [props.modelValue];
};

const getLeadContacts = async () => {
  if (props.isCallApi) {
    const commonApi = new ApiCrud(search);
    return await commonApi
      .all("/lead/lead/filter/lead-contact")
      .then(({ data }) => {
        leadContacts.value = data.data.map((e) => ({
          ...e,
          title: `${e.name || ""} (${e.contact || ""})`.trim(),
        }));
        if (data.data.length < 1 && !props.isSearch) {
          leadContacts.value = [
            {
              lead_id: "mValue_" + search.search_data,
              name: search.search_data,
              title: search.search_data,
            },
          ];
          model.value = "mValue_" + search.search_data;
        }
        return data.data;
      });
  }
};

const searchData = debounce(async () => {
  try {
    await getLeadContacts();
  } finally {
    isLoading.value = false;
  }
}, 1000);

watch(
  () => search.search_data,
  (val, oldVal) => {
    if (!val || val === oldVal) return;
    const leadContact = leadContacts.value.find((acc) => acc.title === val);

    if (!leadContact) {
      isLoading.value = true;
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
    const exists = leadContacts.value.some((acc) => acc.lead_id == val);
    if (!isFirstModelLoad.value || exists) return;

    if (val) {
      getLeadContacts();
      isFirstModelLoad.value = false;
    }
  },
  { immediate: true },
);

onMounted(async () => {
  if (props.contact) {
    leadContacts.value = [
      {
        lead_id: "mValue_" + props.contact,
        name: props.contact,
        title: props.contact,
      },
    ];
    model.value = "mValue_" + props.contact;
    return;
  }

  if (props.modelValue) {
    setSelectedIds();
    getLeadContacts();
  }

  if (!props.modelValue && props.isOnMounted) {
    getLeadContacts().then((data) => {
      if (props.isSelected) {
        if (props.multiple) {
          search.search_data = null;
          model.value = [data[0]?.lead_id];
        } else {
          model.value = data[0]?.lead_id;
        }
      }
    });
  }
});

onBeforeUnmount(() => {
  search.search_data = "";
  search.lead_id = null;
});

const customFilter = (value, query, item) => {
  if (!query) return true;
  const title = item?.raw?.title || "";
  return title.toLowerCase().includes(query.toLowerCase());
};
</script>

<template>
  <AppAutocomplete
    :width="props.width"
    v-model="model"
    v-model:search="search.search_data"
    :custom-filter="customFilter"
    :label="label"
    :items="leadContacts"
    :clearable="clearable"
    :multiple="multiple"
    :chips="chips"
    :closable-chips="closableChips"
    item-title="title"
    item-value="lead_id"
    :placeholder="placeholder"
    :error-messages="errorMessages"
    :disabled="disabled"
    :loading="isLoading"
  >
    <template #no-data>
      <VListItem>
        <VListItemTitle class="text-grey">
          <span v-if="isLoading"> Searching leads… </span>
          <span v-else-if="search.search_data"> No matching lead found </span>
          <span v-else> Type to search leads </span>
        </VListItemTitle>
      </VListItem>
    </template>
    <template #item="{ props, item }">
      <VListItem
        v-bind="props"
        :title="item?.raw?.name"
        :subtitle="item?.raw?.contact"
      />
    </template>
  </AppAutocomplete>
</template>
