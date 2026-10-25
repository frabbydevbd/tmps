<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import {
  DECISION_STATUSES,
  RISK_KINDS,
  RISK_SEVERITIES,
  RISK_STATUSES,
  decisionStatus,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Decisions and risks of a meeting, each its own record. New ones and
 * changes to their wording need draft minutes; their progress can always be
 * followed up by the people who run the meeting.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
  canManage: { type: Boolean, default: false },
});

const meetingStore = useMeetingStore();
const editable = computed(() => props.canManage && props.meeting.minutes_status === "draft");
const people = computed(() => (props.meeting.participants ?? []).map((row) => row.employee));
const agendaItems = computed(() => (props.meeting.agenda ?? []).map((item, index) => ({ value: item.id, title: `${index + 1}. ${item.title}` })));
const agendaTitle = (id) => agendaItems.value.find((item) => item.value === id)?.title;

// Decisions ---------------------------------------------------------------
const decision = reactive({ open: false, statement: "", rationale: "", owner_id: null, agenda_item_id: null, task_id: null, busy: false });
const taskOptions = ref([]);
const searchTasks = async (text = "") => {
  const response = await $api("/task/active/tasks", { query: { search_data: text ?? "" } });
  taskOptions.value = response.data ?? [];
};
const addDecision = async () => {
  decision.busy = true;
  try {
    await meetingStore.saveOutcome(props.meeting, "decisions", null, {
      statement: decision.statement.trim(),
      rationale: decision.rationale.trim() || null,
      owner_id: decision.owner_id,
      agenda_item_id: decision.agenda_item_id,
      task_id: decision.task_id,
    });
    Object.assign(decision, { open: false, statement: "", rationale: "", owner_id: null, agenda_item_id: null, task_id: null });
  } catch {
    // The error was shown.
  } finally {
    decision.busy = false;
  }
};
const setDecisionStatus = (item, status) => meetingStore.saveOutcome(props.meeting, "decisions", item, { status }).catch(() => {});

// Risks -------------------------------------------------------------------
const risk = reactive({ open: false, kind: "risk", title: "", severity: "medium", owner_id: null, agenda_item_id: null, busy: false });
const addRisk = async () => {
  risk.busy = true;
  try {
    await meetingStore.saveOutcome(props.meeting, "risks", null, {
      kind: risk.kind,
      title: risk.title.trim(),
      severity: risk.severity,
      owner_id: risk.owner_id,
      agenda_item_id: risk.agenda_item_id,
    });
    Object.assign(risk, { open: false, kind: "risk", title: "", severity: "medium", owner_id: null, agenda_item_id: null });
  } catch {
    // The error was shown.
  } finally {
    risk.busy = false;
  }
};
const setRiskStatus = (item, status) => meetingStore.saveOutcome(props.meeting, "risks", item, { status }).catch(() => {});
const kindOf = (value) => RISK_KINDS.find((item) => item.value === value) ?? RISK_KINDS[0];
const severityOf = (value) => RISK_SEVERITIES.find((item) => item.value === value) ?? RISK_SEVERITIES[1];
const riskStatusOf = (value) => RISK_STATUSES.find((item) => item.value === value) ?? RISK_STATUSES[0];
const openRisks = computed(() => (props.meeting.risks ?? []).filter((item) => item.status.value !== "resolved").length);
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <!-- Decisions -->
    <VCard>
      <VCardItem class="py-3">
        <VCardTitle class="text-h6">Decisions</VCardTitle>
        <VCardSubtitle>
          {{ meeting.decisions?.length ?? 0 }} recorded
          <template v-if="meeting.decisions?.length"> · {{ meeting.decisions.filter((item) => item.status.value === "implemented").length }} implemented</template>
        </VCardSubtitle>
        <template v-if="editable && !decision.open" #append>
          <VBtn size="small" variant="tonal" prepend-icon="tabler-gavel" @click="decision.open = true; searchTasks()">Record decision</VBtn>
        </template>
      </VCardItem>
      <VDivider />

      <div v-if="decision.open" class="add-box">
        <AppTextField v-model="decision.statement" density="compact" placeholder="What was decided?" autofocus />
        <AppTextarea v-model="decision.rationale" density="compact" placeholder="Why (optional)" rows="1" auto-grow class="mt-2" />
        <div class="add-grid mt-2">
          <EmployeePicker v-model="decision.owner_id" density="compact" placeholder="Owner" :known="people" />
          <AppSelect v-model="decision.agenda_item_id" density="compact" placeholder="Agenda item" clearable :items="agendaItems" />
          <AppAutocomplete
            v-model="decision.task_id"
            density="compact"
            placeholder="Carried out by task (optional)"
            clearable
            no-filter
            :items="taskOptions"
            :item-title="(item) => `${item.code} · ${item.title}`"
            item-value="id"
            @update:search="searchTasks"
          />
        </div>
        <div class="d-flex justify-end gap-2 mt-2">
          <VBtn size="small" variant="text" color="secondary" @click="decision.open = false">Cancel</VBtn>
          <VBtn size="small" :loading="decision.busy" :disabled="!decision.statement.trim()" @click="addDecision">Record</VBtn>
        </div>
      </div>

      <div v-for="item in meeting.decisions" :key="item.id" class="outcome-row">
        <VIcon :icon="decisionStatus(item.status.value).icon" :color="decisionStatus(item.status.value).color" size="18" class="mt-1" />
        <div class="flex-grow-1 min-w-0">
          <div class="text-body-1 text-high-emphasis">{{ item.statement }}</div>
          <div v-if="item.rationale" class="text-body-2 text-medium-emphasis">{{ item.rationale }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ item.owner?.name ?? "No owner" }} · {{ formatDate(item.decided_on) }}<template v-if="item.agenda_item_id"> · {{ agendaTitle(item.agenda_item_id) }}</template>
            <template v-if="item.task">
              ·
              <RouterLink v-if="item.task.id" :to="{ name: 'task-task-id', params: { id: item.task.id } }">{{ item.task.code }} {{ item.task.status?.name }}</RouterLink>
              <span v-else class="font-mono">{{ item.task.code }}</span>
            </template>
          </div>
        </div>
        <VMenu v-if="props.canManage && meeting.status !== 'cancelled'" location="bottom end">
          <template #activator="{ props: menuProps }">
            <VChip v-bind="menuProps" size="small" variant="tonal" :color="decisionStatus(item.status.value).color" append-icon="tabler-chevron-down">{{ item.status.label }}</VChip>
          </template>
          <VList density="compact">
            <VListItem v-for="option in DECISION_STATUSES" :key="option.value" :active="option.value === item.status.value" @click="setDecisionStatus(item, option.value)">
              <template #prepend><VIcon :icon="option.icon" :color="option.color" size="18" class="me-2" /></template>
              <VListItemTitle>{{ option.title }}</VListItemTitle>
            </VListItem>
            <template v-if="editable">
              <VDivider />
              <VListItem prepend-icon="tabler-trash" title="Remove" class="text-error" @click="meetingStore.removeOutcome(meeting, 'decisions', item).catch(() => {})" />
            </template>
          </VList>
        </VMenu>
        <VChip v-else size="small" variant="tonal" :color="decisionStatus(item.status.value).color">{{ item.status.label }}</VChip>
      </div>
      <VCardText v-if="!meeting.decisions?.length && !decision.open" class="text-body-2 text-medium-emphasis">No decisions recorded.</VCardText>
    </VCard>

    <!-- Risks and issues -->
    <VCard>
      <VCardItem class="py-3">
        <VCardTitle class="text-h6">Risks and issues</VCardTitle>
        <VCardSubtitle>{{ openRisks }} open of {{ meeting.risks?.length ?? 0 }}</VCardSubtitle>
        <template v-if="editable && !risk.open" #append>
          <VBtn size="small" variant="tonal" prepend-icon="tabler-alert-triangle" @click="risk.open = true">Raise</VBtn>
        </template>
      </VCardItem>
      <VDivider />

      <div v-if="risk.open" class="add-box">
        <div class="d-flex gap-2">
          <AppSelect v-model="risk.kind" density="compact" :items="RISK_KINDS" style="max-inline-size: 11rem" />
          <AppTextField v-model="risk.title" density="compact" placeholder="Describe it in a line" class="flex-grow-1" autofocus />
        </div>
        <div class="add-grid mt-2">
          <AppSelect v-model="risk.severity" density="compact" :items="RISK_SEVERITIES" prefix="Severity:" />
          <EmployeePicker v-model="risk.owner_id" density="compact" placeholder="Owner" :known="people" />
          <AppSelect v-model="risk.agenda_item_id" density="compact" placeholder="Agenda item" clearable :items="agendaItems" />
        </div>
        <div class="d-flex justify-end gap-2 mt-2">
          <VBtn size="small" variant="text" color="secondary" @click="risk.open = false">Cancel</VBtn>
          <VBtn size="small" :loading="risk.busy" :disabled="!risk.title.trim()" @click="addRisk">Raise</VBtn>
        </div>
      </div>

      <div v-for="item in meeting.risks" :key="item.id" class="outcome-row" :class="{ 'is-resolved': item.status.value === 'resolved' }">
        <VIcon :icon="kindOf(item.kind.value).icon" :color="severityOf(item.severity.value).color" size="18" class="mt-1" />
        <div class="flex-grow-1 min-w-0">
          <div class="text-body-1 text-high-emphasis outcome-title">{{ item.title }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ item.kind.label }} · {{ item.severity.label }} severity · {{ item.owner?.name ?? "No owner" }}<template v-if="item.agenda_item_id"> · {{ agendaTitle(item.agenda_item_id) }}</template>
          </div>
        </div>
        <VMenu v-if="props.canManage && meeting.status !== 'cancelled'" location="bottom end">
          <template #activator="{ props: menuProps }">
            <VChip v-bind="menuProps" size="small" variant="tonal" :color="riskStatusOf(item.status.value).color" append-icon="tabler-chevron-down">{{ item.status.label }}</VChip>
          </template>
          <VList density="compact">
            <VListItem v-for="option in RISK_STATUSES" :key="option.value" :active="option.value === item.status.value" :title="option.title" @click="setRiskStatus(item, option.value)" />
            <template v-if="editable">
              <VDivider />
              <VListItem prepend-icon="tabler-trash" title="Remove" class="text-error" @click="meetingStore.removeOutcome(meeting, 'risks', item).catch(() => {})" />
            </template>
          </VList>
        </VMenu>
        <VChip v-else size="small" variant="tonal" :color="riskStatusOf(item.status.value).color">{{ item.status.label }}</VChip>
      </div>
      <VCardText v-if="!meeting.risks?.length && !risk.open" class="text-body-2 text-medium-emphasis">Nothing raised.</VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.add-box {
  border-block-end: 1px solid rgba(var(--v-border-color), 0.08);
  padding: 12px 16px;
}

.add-grid {
  display: grid;
  gap: 8px;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
}

.outcome-row {
  display: flex;
  align-items: flex-start;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.06);
  gap: 10px;
  padding-block: 10px;
  padding-inline: 16px;
}

.is-resolved .outcome-title {
  color: rgba(var(--v-theme-on-surface), 0.5);
  text-decoration: line-through;
}
</style>
