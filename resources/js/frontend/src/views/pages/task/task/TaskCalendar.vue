<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { calendarGrid, useTaskStore } from "@/store/features/task/Task.js";
import { dueHint } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

/**
 * Month calendar of tasks on their due date (or start date when there is no
 * due date). Dragging a task to another day moves its dates.
 */
const taskStore = useTaskStore();
const permission = usePermissionStore();
const { smAndDown } = useDisplay();
const MAX_PER_DAY = 3;
// Friday is the day off (config/workload.php default_working_days).
const DAYS_OFF = [5];

const pad = (value) => String(value).padStart(2, "0");
const isoOf = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const today = isoOf(new Date());
const month = computed(() => taskStore.calendarMonth.slice(0, 7));

const monthLabel = computed(() =>
  new Date(`${taskStore.calendarMonth}T00:00:00`).toLocaleDateString(undefined, { month: "long", year: "numeric" }),
);

const placedOn = (task) => task.due_date ?? task.start_date;
const tasksByDay = computed(() => {
  const days = {};
  for (const task of taskStore.calendar.tasks ?? []) {
    const date = placedOn(task);
    if (date) (days[date] ??= []).push(task);
  }
  // Overdue and higher priority first, so the visible three matter most.
  Object.values(days).forEach((list) =>
    list.sort((a, b) => (dueHint(b)?.color === "error") - (dueHint(a)?.color === "error") || (b.priority?.value ?? 0) - (a.priority?.value ?? 0)),
  );

  return days;
});

const weeks = computed(() => {
  const { from } = calendarGrid(taskStore.calendarMonth);
  const start = new Date(`${from}T00:00:00`);
  const days = Array.from({ length: 42 }, (_, index) => {
    const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index);
    const iso = isoOf(date);

    return {
      iso,
      day: date.getDate(),
      isToday: iso === today,
      inMonth: iso.slice(0, 7) === month.value,
      isDayOff: DAYS_OFF.includes(date.getDay()),
      tasks: tasksByDay.value[iso] ?? [],
    };
  });

  return Array.from({ length: 6 }, (_, week) => days.slice(week * 7, week * 7 + 7));
});
const weekdayLabels = computed(() => weeks.value[0].map((day) => new Date(`${day.iso}T00:00:00`).toLocaleDateString(undefined, { weekday: "short" })));

const shownCount = computed(() => weeks.value.flat().filter((day) => day.inMonth).reduce((sum, day) => sum + day.tasks.length, 0));
const agendaDays = computed(() => weeks.value.flat().filter((day) => day.inMonth && day.tasks.length));

const isClosed = (task) => ["done", "cancelled"].includes(task.status?.category);
const canMove = (task) => permission.getPermission.task?.edit && task.abilities?.manage && !task.archived_at;

const dragging = ref(null);
const dropDay = ref(null);
const onDragStart = (event, task) => {
  dragging.value = task;
  event.dataTransfer.effectAllowed = "move";
  event.dataTransfer.setData("text/plain", String(task.id));
};
const onDragEnd = () => {
  dragging.value = null;
  dropDay.value = null;
};
const onDrop = (day) => {
  const task = dragging.value;
  onDragEnd();
  if (task && placedOn(task) !== day.iso) taskStore.moveOnCalendar(task, day.iso);
};

const dayTitle = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "long" });
</script>

<template>
  <div class="calendar" :class="{ 'is-refreshing': taskStore.isLoading }">
    <div class="d-flex flex-wrap align-center gap-2 px-4 py-3">
      <VBtnGroup density="compact" variant="outlined" divided>
        <VBtn icon="tabler-chevron-left" aria-label="Previous month" @click="taskStore.shiftCalendar(-1)" />
        <VBtn @click="taskStore.calendarToday()">Today</VBtn>
        <VBtn icon="tabler-chevron-right" aria-label="Next month" @click="taskStore.shiftCalendar(1)" />
      </VBtnGroup>
      <span class="text-body-1 font-weight-medium ms-2">{{ monthLabel }}</span>
      <span class="text-body-2 text-medium-emphasis">· {{ shownCount }} task{{ shownCount === 1 ? "" : "s" }} due</span>
      <VSpacer />
      <span v-if="taskStore.calendar.undated_count" class="text-body-2 text-medium-emphasis">
        <VIcon icon="tabler-calendar-off" size="16" />
        {{ taskStore.calendar.undated_count }} without dates not shown
      </span>
      <span v-if="!smAndDown" class="text-caption text-medium-emphasis">Drag a task to another day to move it</span>
    </div>

    <VAlert v-if="taskStore.calendar.truncated" type="warning" variant="tonal" density="compact" class="mx-4 mb-3">
      Only the first 500 tasks are shown. Narrow the filters to see the rest.
    </VAlert>

    <!-- Phone: the month as a list of days -->
    <div v-if="smAndDown" class="agenda border-t">
      <div v-for="day in agendaDays" :key="day.iso" class="agenda__day">
        <div class="agenda__date" :class="{ 'text-primary': day.isToday }">{{ dayTitle(day.iso) }}</div>
        <button v-for="task in day.tasks" :key="task.id" type="button" class="cal-task" :class="{ 'is-closed': isClosed(task), 'is-overdue': dueHint(task)?.color === 'error' }" :style="{ '--status': task.status?.color }" @click="taskStore.openDrawer(task.id)">
          <span class="cal-task__code">{{ task.code }}</span>
          <span class="cal-task__title">{{ task.title }}</span>
        </button>
      </div>
      <div v-if="!agendaDays.length" class="text-center text-medium-emphasis pa-8">Nothing due this month.</div>
    </div>

    <div v-else class="cal border-t" role="grid" :aria-label="monthLabel">
      <div class="cal__row cal__head" role="row">
        <div v-for="label in weekdayLabels" :key="label" class="cal__weekday" role="columnheader">{{ label }}</div>
      </div>
      <div v-for="(week, index) in weeks" :key="index" class="cal__row" role="row">
        <div
          v-for="day in week"
          :key="day.iso"
          class="cal__day"
          role="gridcell"
          :class="{ 'is-outside': !day.inMonth, 'is-day-off': day.isDayOff, 'is-drop': dropDay === day.iso }"
          @dragover.prevent="dragging && (dropDay = day.iso)"
          @dragleave="dropDay === day.iso && (dropDay = null)"
          @drop.prevent="onDrop(day)"
        >
          <span class="cal__date" :class="{ 'is-today': day.isToday }">{{ day.day }}</span>
          <button
            v-for="task in day.tasks.slice(0, MAX_PER_DAY)"
            :key="task.id"
            type="button"
            class="cal-task"
            :class="{ 'is-closed': isClosed(task), 'is-overdue': dueHint(task)?.color === 'error', 'is-start': !task.due_date }"
            :style="{ '--status': task.status?.color }"
            :draggable="canMove(task)"
            @dragstart="onDragStart($event, task)"
            @dragend="onDragEnd"
            @click="taskStore.openDrawer(task.id)"
          >
            <VIcon v-if="!task.due_date" icon="tabler-player-play" size="10" class="flex-shrink-0" />
            <!-- The code is in the tooltip; the cell keeps its width for the title. -->
            <span class="cal-task__title">{{ task.title }}</span>
            <VTooltip activator="parent" location="top" open-delay="400">
              {{ task.code }} · {{ task.title }}<br>
              {{ task.status?.name }}<template v-if="task.assignee"> · {{ task.assignee.name }}</template><template v-if="!task.due_date"> · starts this day</template><template v-else-if="dueHint(task)"> · {{ dueHint(task).text }}</template>
            </VTooltip>
          </button>
          <VMenu v-if="day.tasks.length > MAX_PER_DAY" location="bottom start">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="cal__more">+{{ day.tasks.length - MAX_PER_DAY }} more</button>
            </template>
            <VCard width="300">
              <VCardText class="pa-3">
                <div class="text-caption text-medium-emphasis mb-2">{{ dayTitle(day.iso) }}</div>
                <div class="d-flex flex-column gap-1">
                  <button v-for="task in day.tasks" :key="task.id" type="button" class="cal-task" :class="{ 'is-closed': isClosed(task), 'is-overdue': dueHint(task)?.color === 'error' }" :style="{ '--status': task.status?.color }" @click="taskStore.openDrawer(task.id)">
                    <span class="cal-task__code">{{ task.code }}</span>
                    <span class="cal-task__title">{{ task.title }}</span>
                  </button>
                </div>
              </VCardText>
            </VCard>
          </VMenu>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.calendar.is-refreshing .cal,
.calendar.is-refreshing .agenda {
  opacity: 0.6;
}

.cal__row {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
}

.cal__weekday {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  padding-block: 6px;
  padding-inline: 10px;
  text-transform: uppercase;
}

.cal__day {
  display: flex;
  flex-direction: column;
  border-block-start: 1px solid var(--wm-line);
  border-inline-start: 1px solid var(--wm-line);
  gap: 3px;
  min-block-size: 112px;
  min-inline-size: 0;
  padding: 6px;
}

.cal__day:first-child {
  border-inline-start: none;
}

.cal__day.is-day-off {
  background: rgba(var(--v-theme-on-surface), 0.025);
}

.cal__day.is-outside .cal__date,
.cal__day.is-outside .cal-task {
  opacity: 0.45;
}

.cal__day.is-drop {
  background: rgba(var(--v-theme-primary), 0.08);
  box-shadow: inset 0 0 0 2px rgba(var(--v-theme-primary), 0.5);
}

.cal__date {
  align-self: flex-start;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 500;
  line-height: 22px;
  min-inline-size: 22px;
  padding-inline: 6px;
  text-align: center;
}

.cal__date.is-today {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}

.cal-task {
  display: flex;
  align-items: center;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  box-shadow: inset 3px 0 0 var(--status, rgba(var(--v-theme-on-surface), 0.3));
  color: rgb(var(--v-theme-on-surface));
  font-size: 12px;
  gap: 5px;
  inline-size: 100%;
  line-height: 1.3;
  min-inline-size: 0;
  padding-block: 3px;
  padding-inline: 8px 6px;
  text-align: start;
}

.cal-task:hover,
.cal-task:focus-visible {
  background: rgba(var(--v-theme-primary), 0.1);
  outline: none;
}

.cal-task[draggable="true"] {
  cursor: grab;
}

.cal-task.is-overdue {
  background: rgba(var(--v-theme-error), 0.08);
}

.cal-task.is-closed .cal-task__title {
  color: var(--wm-muted);
  text-decoration: line-through;
}

.cal-task.is-start {
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.2);
}

.cal-task__code {
  flex-shrink: 0;
  color: rgb(var(--v-theme-primary));
  font-family: var(--font-mono);
  font-size: 10.5px;
}

.cal-task__title {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cal__more {
  align-self: flex-start;
  color: var(--wm-muted);
  font-size: 11.5px;
  font-weight: 500;
  padding-inline: 8px;
}

.cal__more:hover {
  color: rgb(var(--v-theme-primary));
}

.agenda__day {
  display: flex;
  flex-direction: column;
  border-block-end: 1px solid var(--wm-line);
  gap: 4px;
  padding-block: 10px;
  padding-inline: 16px;
}

.agenda__date {
  font-size: 12.5px;
  font-weight: 600;
}
</style>
