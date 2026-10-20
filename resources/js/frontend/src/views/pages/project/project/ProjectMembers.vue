<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
});

const projectStore = useProjectStore();
const isAddMenuOpen = ref(false);

const memberIds = computed(() => (props.project.members ?? []).map((member) => member.id));
const statsByEmployee = computed(() => Object.fromEntries((props.project.member_stats ?? []).map((row) => [row.employee_id, row])));
const emptyStats = { total: 0, open: 0, done: 0, overdue: 0 };

const rows = computed(() => {
  const people = [
    ...(props.project.manager ? [{ person: props.project.manager, role: "Manager" }] : []),
    ...(props.project.members ?? []).map((person) => ({ person, role: "Member" })),
  ].map((row) => ({ ...row, stats: statsByEmployee.value[row.person.id] ?? emptyStats }));
  const busiest = Math.max(1, ...people.map((row) => row.stats.open));

  return people.map((row) => ({ ...row, share: (row.stats.open * 100) / busiest }));
});

const assignedOpen = computed(() => (props.project.member_stats ?? []).reduce((sum, row) => sum + row.open, 0));
const unassignedOpen = computed(() => Math.max((props.project.task_stats?.open ?? 0) - assignedOpen.value, 0));
const peopleIds = computed(() => [props.project.manager_id, ...memberIds.value]);
const outsiders = computed(() => (props.project.member_stats ?? []).filter((row) => !peopleIds.value.includes(row.employee_id)));

const statCards = computed(() => [
  { label: "People", value: rows.value.length, foot: "Manager and members" },
  { label: "Assigned open", value: assignedOpen.value, foot: "Open tasks with an assignee" },
  { label: "Unassigned open", value: unassignedOpen.value, foot: "Open tasks nobody owns yet", color: unassignedOpen.value ? "warning" : null },
  {
    label: "Outside the team",
    value: outsiders.value.length,
    foot: "Assignees who are not project members",
    color: outsiders.value.length ? "info" : null,
  },
]);

const save = (changes) => projectStore.patch(props.project, changes).catch(() => {});
const addMembers = (ids) => {
  isAddMenuOpen.value = false;
  const added = ids.filter((id) => !memberIds.value.includes(id));
  if (added.length) save({ member_ids: [...memberIds.value, ...added] });
};
const removeMember = (person) => save({ member_ids: memberIds.value.filter((id) => id !== person.id) });
// The old manager stays on as a member so nobody silently loses access.
const makeManager = (person) =>
  save({
    manager_id: person.id,
    member_ids: [...memberIds.value.filter((id) => id !== person.id), props.project.manager_id].filter(Boolean),
  });
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <div class="stat-grid">
      <VCard v-for="card in statCards" :key="card.label" class="pa-4">
        <div class="stat-label">{{ card.label }}</div>
        <div class="stat-value my-1" :class="card.color ? `text-${card.color}` : 'text-high-emphasis'">{{ card.value }}</div>
        <div class="text-caption text-medium-emphasis">{{ card.foot }}</div>
      </VCard>
    </div>

    <VCard>
      <div class="d-flex align-center flex-wrap gap-2 px-4 py-3">
        <h6 class="text-h6">Members</h6>
        <span class="text-caption text-medium-emphasis">Workload counts open tasks assigned in this project</span>
        <VSpacer />
        <VMenu v-if="props.canEdit" v-model="isAddMenuOpen" :close-on-content-click="false" location="bottom end" min-width="320">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" density="compact" prepend-icon="tabler-user-plus">Add member</VBtn>
          </template>
          <VCard class="pa-3">
            <EmployeePicker
              :model-value="[]"
              multiple
              placeholder="Search people"
              density="compact"
              autofocus
              start-open
              :exclude-ids="peopleIds"
              @update:model-value="addMembers"
            />
          </VCard>
        </VMenu>
      </div>
      <VDivider />
      <VTable class="member-table text-no-wrap">
        <thead>
          <tr>
            <th>Person</th>
            <th>Project role</th>
            <th style="min-inline-size: 12rem">Workload</th>
            <th class="text-end">Open</th>
            <th class="text-end">Done</th>
            <th class="text-end">Overdue</th>
            <th v-if="props.canEdit" aria-label="Actions" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.person.id">
            <td>
              <div class="d-flex align-center gap-2">
                <VAvatar :color="avatarColor(row.person.id)" variant="tonal" size="30">
                  <span class="avatar-initials">{{ initials(row.person.name) }}</span>
                </VAvatar>
                <div class="min-w-0">
                  <div class="font-weight-medium text-high-emphasis">{{ row.person.name }}</div>
                  <div v-if="row.person.code" class="text-caption text-medium-emphasis font-mono">{{ row.person.code }}</div>
                </div>
              </div>
            </td>
            <td>
              <VChip size="small" :color="row.role === 'Manager' ? 'primary' : undefined" variant="tonal">{{ row.role }}</VChip>
            </td>
            <td>
              <VProgressLinear :model-value="row.share" :color="row.stats.overdue ? 'warning' : 'primary'" height="6" rounded />
            </td>
            <td class="text-end font-mono">{{ row.stats.open }}</td>
            <td class="text-end font-mono">{{ row.stats.done }}</td>
            <td class="text-end font-mono" :class="{ 'text-error': row.stats.overdue }">{{ row.stats.overdue }}</td>
            <td v-if="props.canEdit" class="text-end pe-2">
              <VMenu v-if="row.role === 'Member'" location="bottom end">
                <template #activator="{ props: menuProps }">
                  <IconBtn v-bind="menuProps" size="small" :aria-label="`Actions for ${row.person.name}`">
                    <VIcon icon="tabler-dots" size="18" />
                  </IconBtn>
                </template>
                <VList density="compact" min-width="190">
                  <VListItem prepend-icon="tabler-user-star" title="Make manager" @click="makeManager(row.person)" />
                  <VListItem prepend-icon="tabler-user-minus" title="Remove from project" base-color="error" @click="removeMember(row.person)" />
                </VList>
              </VMenu>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-if="outsiders.length" class="px-4 py-3 text-body-2 text-medium-emphasis footer-note">
        {{ outsiders.length }} assignee{{ outsiders.length === 1 ? " is" : "s are" }} not on the team. Add them as members if they work on this project.
      </div>
    </VCard>
  </div>
</template>

<style scoped>
.stat-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
  font-size: 22px;
  font-weight: 600;
  line-height: 1.2;
}

.member-table :deep(td) {
  block-size: 52px !important;
}

.avatar-initials {
  font-size: 11px;
  font-weight: 600;
}

.footer-note {
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.02);
}
</style>
