<script setup>
import { formatDate, formatDateTime, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import { addDays, toDateString } from "@/store/features/workload/Workload.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import TaskDrawer from "@/views/pages/task/task/TaskDrawer.vue";

/**
 * Risks found by fixed rules over work the user can see, each with the rule
 * and facts behind it. People who manage the subject acknowledge or dismiss
 * a risk; every response is kept in its history.
 */
const taskStore = useTaskStore();
const STATES = [
  { value: "active", title: "Active" },
  { value: "acknowledged", title: "Acknowledged" },
  { value: "dismissed", title: "Dismissed" },
  { value: "all", title: "All" },
];
const SEVERITY = { high: { color: "error", icon: "tabler-alert-octagon", title: "High" }, medium: { color: "warning", icon: "tabler-alert-triangle", title: "Medium" } };
const SUBJECT_ICON = { task: "tabler-checkbox", milestone: "tabler-flag", employee: "tabler-user" };

const filters = reactive({ state: "active", rule: null, project_id: null });
const data = ref(null);
const isLoading = ref(false);
const isRulesOpen = ref(false);

const load = async () => {
  isLoading.value = true;
  try {
    data.value = (await $api("/insights/risks", { query: { state: filters.state, rule: filters.rule ?? undefined, project_id: filters.project_id ?? undefined } })).data;
  } finally {
    isLoading.value = false;
  }
};
watch(filters, load, { deep: true, immediate: true });

const ruleItems = computed(() => (data.value?.summary.by_rule ?? []).map((rule) => ({ value: rule.rule, title: `${rule.label} (${rule.count})` })));
const projectItems = computed(() => {
  const seen = new Map();
  (data.value?.risks ?? []).forEach((risk) => risk.project && seen.set(risk.project.id, { value: risk.project.id, title: `${risk.project.code} · ${risk.project.name}` }));

  return [...seen.values()];
});
const stats = computed(() => {
  const summary = data.value?.summary ?? {};

  return [
    { title: "Active", value: summary.active ?? 0, hint: `${summary.new ?? 0} not looked at yet` },
    { title: "High", value: summary.high ?? 0, hint: "need attention first", tone: summary.high ? "error" : null },
    { title: "Acknowledged", value: summary.acknowledged ?? 0, hint: "known, still watched" },
    { title: "Dismissed", value: summary.dismissed ?? 0, hint: "hidden until they change" },
  ];
});

// Respond -------------------------------------------------------------------
const dialog = reactive({ open: false, risk: null, action: "acknowledged", note: "", until: null, busy: false });
const DISMISS_FOR = [
  { value: null, title: "Until it changes" },
  { value: 7, title: "For a week" },
  { value: 30, title: "For a month" },
];
const dismissFor = ref(null);
const openDialog = (risk, action) => {
  Object.assign(dialog, { open: true, risk, action, note: "", busy: false });
  dismissFor.value = null;
};
const respond = async (risk, action, extra = {}) => {
  try {
    const response = await $api("/insights/risks/respond", { method: "POST", body: { key: risk.key, action, ...extra } });
    succesAlert(response.message);
    await load();

    return true;
  } catch (error) {
    errorAlert(error.data?.message ?? "Could not update the risk.");

    return false;
  }
};
const submit = async () => {
  dialog.busy = true;
  const until = dialog.action === "dismissed" && dismissFor.value ? addDays(toDateString(new Date()), dismissFor.value) : null;
  if (await respond(dialog.risk, dialog.action, { note: dialog.note.trim() || null, until })) dialog.open = false;
  dialog.busy = false;
};

// History -------------------------------------------------------------------
const history = reactive({ open: false, risk: null, rows: [] });
const ACTION_TEXT = { acknowledged: "acknowledged", dismissed: "dismissed", reopened: "reopened" };
const openHistory = async (risk) => {
  Object.assign(history, { open: true, risk, rows: [] });
  history.rows = (await $api("/insights/risks/history", { query: { key: risk.key } })).data.history;
};

const captionOf = (risk) => [
  risk.project && `${risk.project.code} · ${risk.project.name}`,
  risk.assignee,
  risk.response && `${risk.response.by ?? "Someone"} ${risk.state} ${timeAgo(risk.response.at)}${risk.response.note ? `: “${risk.response.note}”` : ""}`,
].filter(Boolean).join(" · ");

const openSubject = (risk) => {
  if (risk.subject.type === "task") taskStore.openDrawer(risk.subject.id);
};
</script>

<template>
  <div>
    <PageHeader title="Risks" :subtitle="data ? `Found by ${data.rules.length} rules · rules v${data.rules_version} · only work you can see` : 'Found by fixed rules over work you can see'">
      <VBtn variant="text" prepend-icon="tabler-info-circle" @click="isRulesOpen = !isRulesOpen">How risks are found</VBtn>
    </PageHeader>

    <VExpandTransition>
      <VCard v-if="isRulesOpen && data" variant="outlined" class="mb-3">
        <VCardText>
          <div v-for="rule in data.rules" :key="rule.rule" class="rule-row">
            <span class="font-weight-medium">{{ rule.label }}</span>
            <span class="text-medium-emphasis">{{ rule.description }}</span>
          </div>
          <p class="text-caption text-medium-emphasis mb-0 mt-2">The same data always gives the same risks. Thresholds live in config/insights.php; no AI service is used.</p>
        </VCardText>
      </VCard>
    </VExpandTransition>

    <div class="risk-stats mb-3">
      <VCard v-for="stat in stats" :key="stat.title" class="risk-stat">
        <span class="risk-stat__title">{{ stat.title }}</span>
        <span class="risk-stat__value" :class="stat.tone && `text-${stat.tone}`">{{ stat.value }}</span>
        <span class="risk-stat__hint">{{ stat.hint }}</span>
      </VCard>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex flex-wrap align-center gap-2">
          <div class="state-tabs">
          <div class="segmented" role="tablist" aria-label="Risk state">
            <button v-for="item in STATES" :key="item.value" type="button" role="tab" :aria-selected="filters.state === item.value" :class="{ 'is-active': filters.state === item.value }" @click="filters.state = item.value">
              {{ item.title }}
            </button>
          </div>
          </div>
          <FacetMenu v-model="filters.rule" label="Rule" all-label="Any rule" :items="ruleItems" />
          <FacetMenu v-model="filters.project_id" label="Project" all-label="Any project" :items="projectItems" />
          <VSpacer />
          <VProgressCircular v-if="isLoading" indeterminate size="18" width="2" color="primary" />
        </div>
      </VCardText>
    </VCard>

    <VSkeletonLoader v-if="!data" type="list-item-two-line@5" />
    <VCard v-else>
      <div v-for="risk in data.risks" :key="risk.key" class="risk-row" :class="`is-${risk.state}`">
        <VAvatar :color="SEVERITY[risk.severity].color" variant="tonal" rounded size="36">
          <VIcon :icon="SEVERITY[risk.severity].icon" size="20" />
        </VAvatar>
        <div class="min-w-0 flex-grow-1">
          <div class="d-flex flex-wrap align-center gap-2">
            <span class="text-caption font-weight-medium" :class="`text-${SEVERITY[risk.severity].color}`">{{ SEVERITY[risk.severity].title }} · {{ risk.rule_label }}</span>
            <VChip v-if="risk.state === 'acknowledged'" size="x-small" variant="tonal" color="info" prepend-icon="tabler-eye-check">Acknowledged</VChip>
            <VChip v-else-if="risk.state === 'dismissed'" size="x-small" variant="outlined" prepend-icon="tabler-eye-off">Dismissed{{ risk.response?.until ? ` until ${formatDate(risk.response.until)}` : "" }}</VChip>
          </div>
          <div class="risk-row__subject">
            <VIcon :icon="SUBJECT_ICON[risk.subject.type]" size="15" class="text-medium-emphasis" />
            <span v-if="risk.subject.code" class="code-key">{{ risk.subject.code }}</span>
            <a v-if="risk.subject.type === 'task'" href="#" class="text-high-emphasis text-truncate" @click.prevent="openSubject(risk)">{{ risk.subject.label }}</a>
            <RouterLink v-else-if="risk.subject.type === 'milestone' && risk.project" :to="{ name: 'project-project-id', params: { id: risk.project.id }, query: { tab: 'milestones' } }" class="text-high-emphasis text-truncate">{{ risk.subject.label }}</RouterLink>
            <RouterLink v-else :to="{ name: 'workload-workload' }" class="text-high-emphasis text-truncate">{{ risk.subject.label }}</RouterLink>
          </div>
          <div class="text-body-2">{{ risk.reason }}</div>
          <div v-if="captionOf(risk)" class="text-caption text-medium-emphasis">{{ captionOf(risk) }}</div>
        </div>
        <div class="d-flex align-center gap-1 flex-shrink-0">
          <template v-if="risk.can_manage">
            <VBtn v-if="risk.state === 'open'" size="small" variant="tonal" @click="openDialog(risk, 'acknowledged')">Acknowledge</VBtn>
            <VBtn v-if="risk.state !== 'dismissed'" size="small" variant="text" color="secondary" @click="openDialog(risk, 'dismissed')">Dismiss</VBtn>
            <VBtn v-else size="small" variant="text" @click="respond(risk, 'reopened')">Reopen</VBtn>
          </template>
          <IconBtn size="small" :aria-label="`History of ${risk.subject.label}`" @click="openHistory(risk)">
            <VIcon icon="tabler-history" size="18" />
            <VTooltip activator="parent">History</VTooltip>
          </IconBtn>
        </div>
      </div>
      <div v-if="!data.risks.length" class="text-center pa-10">
        <VAvatar color="success" variant="tonal" size="52" class="mb-3"><VIcon icon="tabler-shield-check" size="26" /></VAvatar>
        <div class="text-body-1 font-weight-medium">{{ filters.state === "active" ? "No active risks" : "Nothing here" }}</div>
        <div class="text-body-2 text-medium-emphasis">Risks appear when a rule finds overdue, blocked, idle or overloaded work.</div>
      </div>
    </VCard>

    <VDialog v-model="dialog.open" max-width="460">
      <VCard v-if="dialog.risk" :title="dialog.action === 'dismissed' ? 'Dismiss risk' : 'Acknowledge risk'">
        <VCardText class="d-flex flex-column gap-3">
          <div class="text-body-2"><b>{{ dialog.risk.subject.code ?? dialog.risk.subject.label }}</b> — {{ dialog.risk.reason }}</div>
          <AppSelect v-if="dialog.action === 'dismissed'" v-model="dismissFor" label="Hide it" :items="DISMISS_FOR" />
          <AppTextarea v-model="dialog.note" :label="dialog.action === 'dismissed' ? 'Why is it not a risk? (optional)' : 'What is being done? (optional)'" rows="2" auto-grow counter="500" />
          <p class="text-caption text-medium-emphasis mb-0">
            {{ dialog.action === "dismissed" ? "It comes back when its situation changes, such as a new due date." : "It stays on the list, marked as known." }}
          </p>
        </VCardText>
        <VCardActions class="px-6 pb-5">
          <VSpacer />
          <VBtn variant="text" @click="dialog.open = false">Cancel</VBtn>
          <VBtn variant="flat" :loading="dialog.busy" @click="submit">{{ dialog.action === "dismissed" ? "Dismiss" : "Acknowledge" }}</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="history.open" max-width="520">
      <VCard v-if="history.risk" :title="`History · ${history.risk.rule_label}`" :subtitle="history.risk.subject.code ?? history.risk.subject.label">
        <VCardText>
          <div v-for="(row, index) in history.rows" :key="index" class="history-row" :class="{ 'is-older': !row.current }">
            <VIcon :icon="row.action === 'dismissed' ? 'tabler-eye-off' : row.action === 'reopened' ? 'tabler-refresh' : 'tabler-eye-check'" size="16" />
            <div class="flex-grow-1">
              <b>{{ row.by ?? "Someone" }}</b> {{ ACTION_TEXT[row.action] }}<template v-if="row.until"> until {{ formatDate(row.until) }}</template>
              <span v-if="!row.current" class="text-caption text-medium-emphasis"> (an earlier situation)</span>
              <div v-if="row.note" class="text-medium-emphasis">“{{ row.note }}”</div>
            </div>
            <span class="text-caption text-medium-emphasis text-no-wrap">{{ formatDateTime(row.at) }}</span>
          </div>
          <div v-if="!history.rows.length" class="text-body-2 text-medium-emphasis">No responses yet.</div>
        </VCardText>
      </VCard>
    </VDialog>

    <TaskDrawer />
  </div>
</template>

<style scoped>
.risk-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}

.risk-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding-block: 14px;
  padding-inline: 16px;
}

.risk-stat__title {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.risk-stat__value {
  font-size: 24px;
  font-weight: 700;
}

.risk-stat__hint {
  color: var(--wm-muted);
  font-size: 12px;
}

.state-tabs {
  overflow-x: auto;
  max-inline-size: 100%;
}

.state-tabs .segmented {
  inline-size: max-content;
}

.risk-row {
  display: flex;
  align-items: flex-start;
  border-block-end: 1px solid var(--wm-line);
  gap: 14px;
  padding-block: 14px;
  padding-inline: 20px;
}

.risk-row:last-child {
  border-block-end: none;
}

.risk-row.is-dismissed {
  opacity: 0.7;
}

.risk-row__subject {
  display: flex;
  align-items: center;
  font-size: 14px;
  font-weight: 500;
  gap: 6px;
  margin-block: 2px;
  min-inline-size: 0;
}

.rule-row {
  display: grid;
  font-size: 13px;
  gap: 12px;
  grid-template-columns: 220px 1fr;
  padding-block: 4px;
}

.history-row {
  display: flex;
  align-items: flex-start;
  border-block-end: 1px solid var(--wm-line);
  font-size: 13px;
  gap: 10px;
  padding-block: 8px;
}

.history-row.is-older {
  opacity: 0.7;
}

@media (max-width: 600px) {
  .risk-row {
    flex-wrap: wrap;
  }

  .rule-row {
    grid-template-columns: 1fr;
    gap: 2px;
  }
}
</style>
