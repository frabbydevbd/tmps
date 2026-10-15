<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { ref } from "vue";

const props = defineProps({
  modelValue: [String, Number, Array],
  property: {
    type: Object,
    required: true,
  },
  url: {
    type: String,
    default: null,
  },
  errorData: { type: String, default: "" },
  query: {
    type: Object,
    default: () => ({}),
  },
});

const emit = defineEmits(["update:modelValue"]);
const isSnackbarVisible = ref(false);
const menu = ref(false);
const oldValue = ref(props.property?.value);

const model = computed({
  get: () => props.modelValue,
  set: (val) => emit("update:modelValue", val),
});

const date_model = ref(null);
const api = new ApiCrud({});
const form = api.form({
  ...props.query,
  property_id: props.property?.id,
  value: null,
});

const errorMessage = ref(null);

const updateData = (value = null) => {
  let formattedValue = value;
  if (value) {
    formattedValue = getDateFormat(value);
    model.value = formattedValue || model.value;
  }

  const finalValue = formattedValue || model.value;

  if (props.url && oldValue.value != finalValue && form.value != finalValue) {
    form.value = finalValue;
    errorMessage.value = null;
    form
      .post(props.url, {
        clean: false,
        showMessage: false,
      })
      .then(({ data }) => {
        oldValue.value = finalValue;
        isSnackbarVisible.value = true;
      })
      .catch((err) => {
        errorMessage.value = err?.data?.message;
      });
  }
};

const getDateFormat = (value) => {
  const date = new Date(value);
  return (
    date.getFullYear() +
    "-" +
    String(date.getMonth() + 1).padStart(2, "0") +
    "-" +
    String(date.getDate()).padStart(2, "0")
  );
};

const formattedDate = computed(() => {
  if (!model.value && !date_model.value) return "";
  const d = new Date(date_model.value || model.value);
  return d.toLocaleDateString("en-GB", {
    day: "numeric",
    month: "long",
    year: "numeric",
  });
});
</script>

<template>
  <div v-if="property?.field_type == 'single_line_text'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VTextField
      v-model="model"
      placeholder="--"
      variant="underlined"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
    />
  </div>

  <div v-if="property?.field_type == 'multiple_line_text'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VTextarea
      v-model="model"
      placeholder="--"
      persistent-placeholder
      rows="2"
      variant="underlined"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
    />
  </div>

  <div v-if="property?.field_type == 'number'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VTextField
      v-model="model"
      placeholder="--"
      type="number"
      variant="underlined"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
    />
  </div>

  <div v-if="property?.field_type == 'dropdown_select'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VAutocomplete
      v-model="model"
      variant="underlined"
      placeholder="--"
      item-title="label"
      item-value="id"
      :items="property.options"
      @blur="updateData()"
      :clearable="property.required_status == 1"
      :error-messages="errorMessage || errorData"
    />
  </div>

  <div v-if="property?.field_type == 'dropdown_multiple_select'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VAutocomplete
      multiple
      chips
      v-model="model"
      placeholder="--"
      variant="underlined"
      item-title="label"
      item-value="id"
      :items="property.options"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
      :clearable="property.required_status == 1"
    />
  </div>

  <div v-if="property?.field_type == 'single_checkbox'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VAutocomplete
      v-model="model"
      variant="underlined"
      placeholder="--"
      item-title="label"
      item-value="id"
      :items="[
        {
          id: '1',
          label: 'Yes',
        },
        {
          id: '2',
          label: 'No',
        },
      ]"
      @blur="updateData()"
      :clearable="property.required_status == 1"
      :error-messages="errorMessage || errorData"
    />
  </div>

  <div v-if="property?.field_type == 'multiple_checkbox'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VAutocomplete
      multiple
      chips
      v-model="model"
      placeholder="--"
      variant="underlined"
      item-title="label"
      item-value="id"
      :items="property.options"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
      :clearable="property.required_status == 1"
    />
  </div>

  <div v-if="property?.field_type == 'radio_select'" class="mt-4">
    <label class="custom-lable">
      {{ property.label }}
      <span :class="property.required_status == 3 ? 'text-error' : ''">{{
        property.required_status == 1 ? "" : "*"
      }}</span>
    </label>
    <VAutocomplete
      v-model="model"
      variant="underlined"
      placeholder="--"
      item-title="label"
      item-value="id"
      :items="property.options"
      @blur="updateData()"
      :error-messages="errorMessage || errorData"
      :clearable="property.required_status == 1"
    />
  </div>

  <div class="mt-4" v-if="property?.field_type == 'datepicker'">
    <VMenu v-model="menu" :close-on-content-click="false">
      <template #activator="{ props }">
        <label class="custom-lable">
          {{ property.label }}
          <span :class="property.required_status == 3 ? 'text-error' : ''">{{
            property.required_status == 1 ? "" : "*"
          }}</span>
        </label>
        <VTextField
          v-model="formattedDate"
          placeholder="--"
          v-bind="props"
          variant="underlined"
          readonly
          :error-messages="errorMessage || errorData"
        />
      </template>
      <VDatePicker
        v-model="date_model"
        @update:model-value="
          (value) => {
            updateData(value);
            menu = false;
          }
        "
      />
    </VMenu>
  </div>
  <VSnackbar v-model="isSnackbarVisible" location="top end">
    Successfully Updated.
    <template #actions>
      <VBtn color="error" @click="isSnackbarVisible = false"> Close </VBtn>
    </template>
  </VSnackbar>
</template>

<style scoped>
.v-input--density-comfortable {
  --v-input-padding-top: 0px;
}
.custom-lable {
  font-size: calc(13px * var(--font-scale, 1));
}
</style>
