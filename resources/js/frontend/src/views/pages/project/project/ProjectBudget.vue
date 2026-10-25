<script setup>
import { shortDate } from "@/views/pages/project/project/projectDisplay.js";
import { formatDateTime, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import Swal from "sweetalert2";

/**
 * Budget and recorded costs of one project. A running total for planning,
 * not accounting. Only shown to people with the budget permission.
 */
const props = defineProps({
  project: { type: Object, required: true },
});
const emit = defineEmits(["changed"]);

const CATEGORIES = [
  { value: "labour", title: "Labour" },
  { value: "software", title: "Software & licences" },
  { value: "hardware", title: "Hardware" },
  { value: "services", title: "Services & contractors" },
  { value: "travel", title: "Travel" },
  { value: "other", title: "Other" },
];
const CATEGORY_COLORS = { labour: "primary", software: "info", hardware: "secondary", services: "warning", travel: "success", other: "error" };

const budget = ref(null);
const isLoading = ref(false);
const firstError = (error, fallback) => Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;

const money = (value, currency = budget.value?.currency) =>
  value === null || value === undefined
    ? "—"
    : `${currency ?? ""} ${Number(value).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`.trim();

const load = async () => {
  isLoading.value = true;
  try {
    const response = await $api(`/project/project/${props.project.id}/budget`);
    budget.value = response.data;
  } finally {
    isLoading.value = false;
  }
};

const used = computed(() => budget.value?.percent_used);
const usedColor = computed(() => (used.value === null ? "primary" : used.value >= 100 ? "error" : used.value >= 85 ? "warning" : "success"));
const categoryTotal = computed(() => Math.max(1, ...(budget.value?.by_category ?? []).map((row) => row.amount)));

const cards = computed(() => [
  { label: "Budget", value: budget.value?.amount === null ? "Not set" : money(budget.value?.amount) },
  { label: "Spent", value: money(budget.value?.spent), foot: `${budget.value?.entries?.length ?? 0} cost entries` },
  {
    label: "Remaining",
    value: money(budget.value?.remaining),
    color: budget.value?.remaining < 0 ? "error" : null,
    foot: budget.value?.remaining < 0 ? "Over budget" : null,
  },
  { label: "Used", value: used.value === null ? "—" : `${used.value}%`, color: used.value >= 100 ? "error" : used.value >= 85 ? "warning" : null },
]);

// Budget dialog --------------------------------------------------------------
const isBudgetOpen = ref(false);
const budgetDraft = reactive({ budget_amount: null, currency: "" });
const openBudget = () => {
  Object.assign(budgetDraft, { budget_amount: budget.value?.amount, currency: budget.value?.currency });
  isBudgetOpen.value = true;
};
const saveBudget = async () => {
  try {
    const response = await $api(`/project/project/${props.project.id}/budget`, {
      method: "PUT",
      body: { budget_amount: budgetDraft.budget_amount === "" ? null : budgetDraft.budget_amount, currency: budgetDraft.currency || null },
    });
    budget.value = response.data;
    isBudgetOpen.value = false;
    succesAlert(response.message);
    emit("changed");
  } catch (error) {
    errorAlert(firstError(error, "Could not save the budget."));
  }
};

// Cost dialog ----------------------------------------------------------------
const isCostOpen = ref(false);
const editingCost = ref(null);
const costDraft = reactive({ category: "software", description: "", amount: null, incurred_on: null });
const costErrors = ref({});
const openCost = (entry = null) => {
  editingCost.value = entry;
  Object.assign(costDraft, {
    category: entry?.category.value ?? "software",
    description: entry?.description ?? "",
    amount: entry?.amount ?? null,
    incurred_on: entry?.incurred_on ?? new Date().toISOString().slice(0, 10),
  });
  costErrors.value = {};
  isCostOpen.value = true;
};
const saveCost = async () => {
  costErrors.value = {};
  try {
    const url = editingCost.value
      ? `/project/project/${props.project.id}/costs/${editingCost.value.id}`
      : `/project/project/${props.project.id}/costs`;
    const response = await $api(url, { method: editingCost.value ? "PUT" : "POST", body: { ...costDraft } });
    succesAlert(response.message);
    isCostOpen.value = false;
    await load();
    emit("changed");
  } catch (error) {
    costErrors.value = error.data?.errors ?? {};
    if (!Object.keys(costErrors.value).length) errorAlert(firstError(error, "Could not save the cost."));
  }
};
const removeCost = async (entry) => {
  const result = await Swal.fire({
    title: "Remove this cost?",
    text: `${entry.description} · ${money(entry.amount)}`,
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Remove</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#d33",
    cancelButtonColor: "#3085d6",
  });
  if (!result.isConfirmed) return;
  try {
    const response = await $api(`/project/project/${props.project.id}/costs/${entry.id}`, { method: "DELETE" });
    succesAlert(response.message);
    await load();
    emit("changed");
  } catch (error) {
    errorAlert(firstError(error, "Could not remove the cost."));
  }
};

onMounted(load);
watch(() => props.project.id, load);
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <VCard v-if="isLoading && !budget">
      <VSkeletonLoader type="heading, paragraph, table-row@3" />
    </VCard>

    <template v-else-if="budget">
      <div class="stat-grid">
        <VCard v-for="card in cards" :key="card.label" class="pa-4">
          <div class="stat-label">{{ card.label }}</div>
          <div class="stat-value my-1" :class="card.color ? `text-${card.color}` : 'text-high-emphasis'">{{ card.value }}</div>
          <div class="text-caption text-medium-emphasis">{{ card.foot ?? " " }}</div>
        </VCard>
      </div>

      <VCard>
        <VCardText>
          <div class="d-flex align-center gap-2 mb-3">
            <h6 class="text-h6">Spending</h6>
            <span class="text-caption text-medium-emphasis">A running total for planning, not accounting.</span>
            <VSpacer />
            <VBtn v-if="budget.can_edit" variant="tonal" size="small" prepend-icon="tabler-coin" @click="openBudget">
              {{ budget.amount === null ? "Set budget" : "Change budget" }}
            </VBtn>
          </div>
          <template v-if="budget.amount !== null">
            <VProgressLinear :model-value="Math.min(used ?? 0, 100)" :color="usedColor" height="10" rounded class="mb-1" />
            <div class="d-flex text-caption text-medium-emphasis mb-4">
              <span>{{ money(budget.spent) }} spent</span>
              <VSpacer />
              <span>{{ money(budget.amount) }} budget</span>
            </div>
          </template>
          <VAlert v-else type="info" variant="tonal" density="compact" class="mb-4">
            No budget yet. Costs still add up; set a budget to track how much of it is used.
          </VAlert>

          <div v-if="budget.by_category.length" class="category-grid">
            <div v-for="row in budget.by_category" :key="row.category">
              <div class="d-flex text-body-2 mb-1">
                <span>{{ row.label }}</span>
                <VSpacer />
                <span class="font-mono">{{ money(row.amount) }}</span>
              </div>
              <VProgressLinear :model-value="(row.amount * 100) / categoryTotal" :color="CATEGORY_COLORS[row.category]" height="5" rounded />
            </div>
          </div>
        </VCardText>
      </VCard>

      <VCard>
        <div class="d-flex align-center gap-2 px-4 py-3">
          <h6 class="text-h6">Costs</h6>
          <VSpacer />
          <VBtn v-if="budget.can_edit" density="compact" prepend-icon="tabler-plus" @click="openCost()">Record cost</VBtn>
        </div>
        <VDivider />
        <VTable v-if="budget.entries.length" class="text-no-wrap">
          <thead>
            <tr>
              <th>Date</th>
              <th>Description</th>
              <th>Category</th>
              <th class="text-end">Amount</th>
              <th>Recorded by</th>
              <th v-if="budget.can_edit" aria-label="Actions" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="entry in budget.entries" :key="entry.id">
              <td class="font-mono text-body-2">{{ shortDate(entry.incurred_on) }}</td>
              <td class="text-wrap">{{ entry.description }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="CATEGORY_COLORS[entry.category.value]">{{ entry.category.label }}</VChip>
              </td>
              <td class="text-end font-mono">{{ money(entry.amount) }}</td>
              <td class="text-body-2 text-medium-emphasis">
                {{ entry.createdBy?.name ?? "—" }} · {{ timeAgo(entry.created_at) }}
                <VTooltip activator="parent">{{ formatDateTime(entry.created_at) }}</VTooltip>
              </td>
              <td v-if="budget.can_edit" class="text-end">
                <IconBtn size="small" @click="openCost(entry)"><VIcon icon="tabler-edit" size="18" /></IconBtn>
                <IconBtn size="small" color="error" @click="removeCost(entry)"><VIcon icon="tabler-trash" size="18" /></IconBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <VCardText v-else class="text-center text-body-2 text-medium-emphasis py-8">No costs recorded yet.</VCardText>
      </VCard>
    </template>

    <VDialog v-model="isBudgetOpen" :width="$vuetify.display.smAndDown ? 'auto' : 440">
      <DialogCloseBtn @click="isBudgetOpen = false" />
      <VCard title="Project budget" subtitle="Leave the amount empty to remove the budget.">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="saveBudget">
            <VRow>
              <VCol cols="8">
                <AppTextField v-model="budgetDraft.budget_amount" label="Amount" type="number" min="0" step="0.01" autofocus />
              </VCol>
              <VCol cols="4">
                <AppTextField v-model="budgetDraft.currency" label="Currency" maxlength="3" placeholder="BDT" />
              </VCol>
            </VRow>
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isBudgetOpen = false">Cancel</VBtn>
              <VBtn type="submit">Save</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog v-model="isCostOpen" :width="$vuetify.display.smAndDown ? 'auto' : 520">
      <DialogCloseBtn @click="isCostOpen = false" />
      <VCard :title="editingCost ? 'Edit cost' : 'Record cost'">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="saveCost">
            <AppTextField v-model="costDraft.description" label="Description" placeholder="e.g. Staging server for March" autofocus :error-messages="costErrors.description" />
            <VRow>
              <VCol cols="12" md="6">
                <AppSelect v-model="costDraft.category" label="Category" :items="CATEGORIES" :error-messages="costErrors.category" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="costDraft.amount" label="Amount" type="number" min="0" step="0.01" :prefix="budget?.currency" :error-messages="costErrors.amount" />
              </VCol>
            </VRow>
            <AppDateTimePicker
              v-model="costDraft.incurred_on"
              label="Incurred on"
              :config="{ dateFormat: 'Y-m-d', maxDate: 'today' }"
              :error-messages="costErrors.incurred_on"
            />
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isCostOpen = false">Cancel</VBtn>
              <VBtn type="submit" :disabled="!costDraft.description.trim() || !costDraft.amount">{{ editingCost ? "Save" : "Record cost" }}</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.stat-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
}

.stat-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.stat-value {
  font-family: var(--font-mono);
  font-size: 20px;
  font-weight: 600;
  line-height: 1.25;
}

.category-grid {
  display: grid;
  gap: 12px 24px;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}
</style>
