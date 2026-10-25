<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { TASK_PRIORITIES, priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import InlineEditText from "@/views/pages/task/task/InlineEditText.vue";
import ScheduleSuggestionDialog from "@/views/pages/task/task/ScheduleSuggestionDialog.vue";
import { avatarColor, dueHint, effortSummary, formatDate, formatEstimate, formatPoints, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  editable: { type: Boolean, default: false },
  // Drawer use: no card chrome and no organization breakdown.
  compact: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const canOpenProjects = computed(() => usePermissionStore().getPermission.project?.access);
const due = computed(() => dueHint(props.task));
const people = computed(() => [props.task.assignee, props.task.reviewer, ...(props.task.members ?? []), ...(props.task.followers ?? [])].filter(Boolean));

const SOURCE_LABELS = { assignee: "Assignee", member: "Supporting member", creator: "Creator", manual: "Filed under" };

const save = (changes) => taskStore.patchTask(props.task, changes).catch(() => {});
const isSuggestOpen = ref(false);
const canSuggest = computed(() => props.editable && !["done", "cancelled"].includes(props.task.status?.category));

const saveEstimate = (hours, resolve, reject) => {
  const minutes = hours === null ? null : Math.round(Number(hours) * 60);
  if (minutes !== null && (!Number.isFinite(minutes) || minutes < 1)) {
    errorAlert("Enter the estimate in hours, e.g. 1.5");
    reject();

    return;
  }
  taskStore.patchTask(props.task, { estimate_minutes: minutes }).then(resolve, reject);
};

const savePoints = (points, resolve, reject) => {
  const value = points === null || points === "" ? null : Number(points);
  if (value !== null && (!Number.isInteger(value) || value < 0 || value > 100)) {
    errorAlert("Enter story points as a whole number from 0 to 100.");
    reject();

    return;
  }
  taskStore.patchTask(props.task, { story_points: value }).then(resolve, reject);
};

const effort = computed(() => effortSummary(props.task));

// Admin-defined fields. Inactive ones show only while they still hold a value.
const saveCustomField = (field, value) => taskStore.saveCustomField(props.task, field.id, value).catch(() => {});
const saveCustomText = (field) => (value, resolve, reject) => {
  if (field.type === "number" && value !== null && !Number.isFinite(Number(value))) {
    errorAlert(`${field.name} must be a number.`);
    reject();

    return;
  }
  taskStore.saveCustomField(props.task, field.id, value).then(resolve, reject);
};
const customDisplay = (field) => {
  if (field.value === null || field.value === undefined) return null;
  if (field.type === "checkbox") return field.value ? "Yes" : "No";
  if (field.type === "date") return formatDate(field.value);

  return String(field.value);
};

const loadProjects = (searchText = "") => taskStore.fetchProjectOptions(searchText ?? "", props.task.project);
const projectLabel = (project) => (project ? `${project.code} · ${project.name}` : "");
const loadMilestones = () => taskStore.fetchMilestoneOptions(props.task.project_id, props.task.milestone);
const milestoneItems = computed(() =>
  taskStore.milestoneOptions.length && taskStore.milestoneOptions.every((item) => item.project_id === props.task.project_id)
    ? taskStore.milestoneOptions
    : [props.task.milestone].filter(Boolean),
);
const milestoneLabel = (milestone) => (milestone ? `${milestone.name}${milestone.due_date ? ` · ${formatDate(milestone.due_date)}` : ""}` : "");

const unitLabel = (unit) =>
  [unit.department?.name, unit.team?.name, unit.branch?.name].filter(Boolean).join(" · ") || "Whole company";

watch(
  () => props.task.company_id,
  (companyId) => taskStore.fetchTagOptions(companyId),
  { immediate: true },
);
</script>

<template>
  <VCard :flat="props.compact" :variant="props.compact ? 'text' : undefined">
    <VCardItem v-if="!props.compact">
      <VCardTitle>Details</VCardTitle>
    </VCardItem>
    <VCardText class="details" :class="{ 'pa-0': props.compact }">
      <div class="details__label">Project</div>
      <div>
        <AppAutocomplete
          v-if="props.editable"
          :model-value="props.task.project_id"
          :items="taskStore.projectOptions.length ? taskStore.projectOptions : [props.task.project].filter(Boolean)"
          :item-title="projectLabel"
          item-value="id"
          placeholder="No project"
          density="compact"
          clearable
          no-filter
          no-data-text="No open projects found"
          @update:focused="$event && loadProjects()"
          @update:search="loadProjects"
          @update:model-value="($event ?? null) !== props.task.project_id && save({ project_id: $event ?? null })"
        />
        <RouterLink
          v-else-if="props.task.project && canOpenProjects"
          :to="{ name: 'project-project-id', params: { id: props.task.project.id } }"
        >
          {{ projectLabel(props.task.project) }}
        </RouterLink>
        <span v-else-if="props.task.project">{{ projectLabel(props.task.project) }}</span>
        <span v-else class="text-disabled">No project</span>
      </div>

      <template v-if="props.task.project_id">
        <div class="details__label">Milestone</div>
        <div>
          <AppAutocomplete
            v-if="props.editable"
            :model-value="props.task.milestone_id"
            :items="milestoneItems"
            :item-title="milestoneLabel"
            item-value="id"
            placeholder="No milestone"
            density="compact"
            clearable
            prepend-inner-icon="tabler-flag"
            no-data-text="This project has no open milestones"
            @update:focused="$event && loadMilestones()"
            @update:model-value="($event ?? null) !== props.task.milestone_id && save({ milestone_id: $event ?? null })"
          />
          <span v-else-if="props.task.milestone" class="d-inline-flex align-center gap-1">
            <VIcon icon="tabler-flag" size="16" :color="props.task.milestone.is_completed ? 'success' : undefined" />
            {{ milestoneLabel(props.task.milestone) }}
          </span>
          <span v-else class="text-disabled">No milestone</span>
        </div>
      </template>

      <div class="details__label">Assignee</div>
      <div>
        <EmployeePicker
          v-if="props.editable"
          :model-value="props.task.assignee_id"
          show-workload
          :known="people"
          placeholder="Unassigned"
          density="compact"
          @update:model-value="save({ assignee_id: $event })"
        />
        <div v-else-if="props.task.assignee" class="d-flex align-center gap-2">
          <VAvatar :color="avatarColor(props.task.assignee.id)" variant="tonal" size="28">
            <span class="text-caption">{{ initials(props.task.assignee.name) }}</span>
          </VAvatar>
          {{ props.task.assignee.name }}
        </div>
        <span v-else class="text-disabled">Unassigned</span>
      </div>

      <div class="details__label">Reviewer</div>
      <div>
        <EmployeePicker
          v-if="props.editable"
          :model-value="props.task.reviewer_id"
          :known="people"
          :exclude-ids="props.task.assignee_id ? [props.task.assignee_id] : []"
          placeholder="No review needed"
          density="compact"
          @update:model-value="save({ reviewer_id: $event })"
        />
        <div v-else-if="props.task.reviewer" class="d-flex align-center gap-2">
          <VAvatar :color="avatarColor(props.task.reviewer.id)" variant="tonal" size="28">
            <span class="text-caption">{{ initials(props.task.reviewer.name) }}</span>
          </VAvatar>
          {{ props.task.reviewer.name }}
        </div>
        <span v-else class="text-disabled">No review needed</span>
      </div>

      <div class="details__label">Members</div>
      <div>
        <EmployeePicker
          v-if="props.editable"
          :model-value="(props.task.members ?? []).map((m) => m.id)"
          multiple
          :known="people"
          :exclude-ids="props.task.assignee_id ? [props.task.assignee_id] : []"
          placeholder="Add people who help"
          density="compact"
          @update:model-value="save({ member_ids: $event })"
        />
        <span v-else-if="!props.task.members?.length" class="text-disabled">None</span>
        <VChip v-for="member in props.editable ? [] : props.task.members" :key="member.id" size="small" class="me-1 mb-1">
          {{ member.name }}
        </VChip>
      </div>

      <div class="details__label">Followers</div>
      <div>
        <EmployeePicker
          v-if="props.editable"
          :model-value="(props.task.followers ?? []).map((f) => f.id)"
          multiple
          :known="people"
          placeholder="Keep people informed"
          density="compact"
          @update:model-value="save({ follower_ids: $event })"
        />
        <span v-else-if="!props.task.followers?.length" class="text-disabled">None</span>
        <VChip v-for="follower in props.editable ? [] : props.task.followers" :key="follower.id" size="small" variant="outlined" class="me-1 mb-1">
          {{ follower.name }}
        </VChip>
      </div>

      <div class="details__label">Priority</div>
      <div>
        <VMenu :disabled="!props.editable">
          <template #activator="{ props: menuProps }">
            <VChip v-bind="menuProps" :color="priorityColor(props.task.priority?.value)" variant="tonal" prepend-icon="tabler-flag">
              {{ props.task.priority?.label }}
              <VIcon v-if="props.editable" icon="tabler-chevron-down" size="14" end />
            </VChip>
          </template>
          <VList density="compact">
            <VListItem v-for="priority in TASK_PRIORITIES" :key="priority.value" @click="save({ priority: priority.value })">
              <template #prepend>
                <VIcon icon="tabler-flag" :color="priority.color" size="18" class="me-2" />
              </template>
              <VListItemTitle>{{ priority.title }}</VListItemTitle>
            </VListItem>
          </VList>
        </VMenu>
      </div>

      <div class="details__label">Start date</div>
      <div>
        <AppDateTimePicker
          v-if="props.editable"
          :model-value="props.task.start_date"
          density="compact"
          placeholder="None"
          clearable
          :config="{ dateFormat: 'Y-m-d' }"
          @update:model-value="($event || null) !== props.task.start_date && save({ start_date: $event || null })"
        />
        <span v-else>{{ formatDate(props.task.start_date) }}</span>
      </div>

      <div class="details__label">Due date</div>
      <div>
        <AppDateTimePicker
          v-if="props.editable"
          :model-value="props.task.due_date"
          density="compact"
          placeholder="None"
          clearable
          :config="{ dateFormat: 'Y-m-d', minDate: props.task.start_date }"
          @update:model-value="($event || null) !== props.task.due_date && save({ due_date: $event || null })"
        />
        <span v-else>{{ formatDate(props.task.due_date) }}</span>
        <div v-if="due" class="text-caption" :class="`text-${due.color}`">{{ due.text }}</div>
        <button v-if="canSuggest" type="button" class="suggest-link" @click="isSuggestOpen = true">
          <VIcon icon="tabler-calendar-search" size="14" /> Suggest dates
        </button>
        <ScheduleSuggestionDialog v-model="isSuggestOpen" :task="props.task" />
      </div>

      <div class="details__label">Estimate</div>
      <div>
        <div class="d-flex align-center flex-wrap column-gap-1">
          <InlineEditText
            :model-value="props.task.story_points"
            :editable="props.editable"
            type="number"
            placeholder="Points"
            @save="savePoints"
          >
            <template #default="{ value }">
              <span v-if="value !== null && value !== undefined" class="font-mono">{{ formatPoints(props.task.story_points) }}</span>
              <span v-else class="text-disabled">{{ props.editable ? "Add points" : "No points" }}</span>
            </template>
          </InlineEditText>
          <span class="text-disabled">·</span>
          <span v-if="props.task.logged_minutes !== undefined" class="text-medium-emphasis">
            {{ props.task.logged_minutes ? formatEstimate(props.task.logged_minutes) : "0h" }} logged of
          </span>
          <InlineEditText
            :model-value="props.task.estimate_minutes ? +(props.task.estimate_minutes / 60).toFixed(2) : null"
            :editable="props.editable"
            type="number"
            placeholder="Add hours"
            @save="saveEstimate"
          >
            <template #default="{ value }">
              <span v-if="value">{{ formatEstimate(props.task.estimate_minutes) }}</span>
              <span v-else class="text-disabled">{{ props.editable ? "add hours" : "no estimate" }}</span>
            </template>
          </InlineEditText>
        </div>
        <template v-if="effort?.percent !== null && effort?.percent !== undefined">
          <div class="effort-bar" :class="{ 'is-over': effort.isOver }" role="progressbar" :aria-valuenow="effort.percent" aria-valuemin="0" aria-valuemax="100">
            <span :style="{ inlineSize: `${effort.percent}%` }" />
          </div>
          <div class="text-caption" :class="effort.isOver ? 'text-error' : 'text-medium-emphasis'">{{ effort.remaining }}</div>
        </template>
      </div>

      <div class="details__label">Tags</div>
      <div>
        <AppCombobox
          v-if="props.editable"
          :model-value="(props.task.tags ?? []).map((tag) => tag.name)"
          multiple
          chips
          closable-chips
          density="compact"
          placeholder="Add tags"
          :items="taskStore.tagOptions.map((tag) => tag.name)"
          @update:model-value="save({ tags: $event })"
        />
        <span v-else-if="!props.task.tags?.length" class="text-disabled">None</span>
        <VChip v-for="tag in props.editable ? [] : props.task.tags" :key="tag.id" size="small" :color="tag.color" variant="tonal" class="me-1">
          {{ tag.name }}
        </VChip>
      </div>

      <template v-for="field in props.task.custom_fields ?? []" :key="`cf-${field.id}`">
        <div class="details__label text-truncate" :title="field.name">{{ field.name }}</div>
        <div>
          <template v-if="props.editable && field.is_active">
            <AppSelect
              v-if="field.type === 'select'"
              :model-value="field.value"
              :items="field.options"
              density="compact"
              placeholder="None"
              clearable
              @update:model-value="($event ?? null) !== field.value && saveCustomField(field, $event ?? null)"
            />
            <AppDateTimePicker
              v-else-if="field.type === 'date'"
              :model-value="field.value"
              density="compact"
              placeholder="None"
              clearable
              :config="{ dateFormat: 'Y-m-d' }"
              @update:model-value="($event || null) !== field.value && saveCustomField(field, $event || null)"
            />
            <VCheckbox
              v-else-if="field.type === 'checkbox'"
              :model-value="!!field.value"
              density="compact"
              hide-details
              :label="field.value ? 'Yes' : 'No'"
              @update:model-value="saveCustomField(field, $event)"
            />
            <InlineEditText
              v-else
              :model-value="field.value"
              :editable="true"
              :type="field.type === 'number' ? 'number' : 'text'"
              :placeholder="field.type === 'number' ? 'Add a number' : 'Add a value'"
              @save="saveCustomText(field)"
            >
              <template #default="{ value }">
                <span v-if="value !== null && value !== undefined && value !== ''" :class="{ 'font-mono': field.type === 'number' }">{{ value }}</span>
                <span v-else class="text-disabled">Add a value</span>
              </template>
            </InlineEditText>
          </template>
          <div v-else-if="props.editable && !field.is_active" class="d-flex align-center gap-1">
            <span>{{ customDisplay(field) }}</span>
            <VBtn icon variant="text" size="x-small" aria-label="Clear value" @click="saveCustomField(field, null)">
              <VIcon icon="tabler-x" size="14" />
              <VTooltip activator="parent">This field is no longer used. Clear it?</VTooltip>
            </VBtn>
          </div>
          <span v-else-if="customDisplay(field) !== null" :class="{ 'font-mono': field.type === 'number' }">{{ customDisplay(field) }}</span>
          <span v-else class="text-disabled">None</span>
          <div v-if="!field.is_active" class="text-caption text-disabled">No longer used</div>
          <div v-else-if="field.help_text && props.editable" class="text-caption text-disabled">{{ field.help_text }}</div>
        </div>
      </template>

      <template v-if="!props.compact">
      <div class="details__label">Organization</div>
      <div>
        <div v-for="unit in props.task.org_units" :key="unit.id" class="mb-2">
          <div class="d-flex align-center gap-1 text-body-2">
            <VIcon icon="tabler-building" size="14" class="text-medium-emphasis" />
            <span class="font-weight-medium">{{ unit.company?.name }}</span>
          </div>
          <div class="text-caption text-medium-emphasis ps-5">
            {{ unitLabel(unit) }}
            <template v-if="unit.employee"> · via {{ unit.employee.name }} ({{ SOURCE_LABELS[unit.source]?.toLowerCase() }})</template>
          </div>
        </div>
        <div class="text-caption text-disabled">Set automatically from the people on this task.</div>
      </div>

      </template>

      <div class="details__label">Reporter</div>
      <div :class="{ 'pt-2': props.compact }">{{ props.task.createdBy?.name ?? "System" }}</div>
    </VCardText>
  </VCard>
</template>

<style scoped>
.details {
  display: grid;
  align-items: start;
  gap: 14px 12px;
  grid-template-columns: 6.5rem minmax(0, 1fr);
}

.details__label {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.8125rem;
  padding-block-start: 8px;
}
.effort-bar {
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.08);
  block-size: 5px;
  margin-block: 6px 3px;
  max-inline-size: 14rem;
}

.effort-bar > span {
  display: block;
  background: rgb(var(--v-theme-primary));
  block-size: 100%;
}

.effort-bar.is-over > span {
  background: rgb(var(--v-theme-error));
}
.suggest-link {
  display: inline-flex;
  align-items: center;
  color: rgb(var(--v-theme-primary));
  font-size: 12px;
  gap: 4px;
  margin-block-start: 4px;
}
</style>
