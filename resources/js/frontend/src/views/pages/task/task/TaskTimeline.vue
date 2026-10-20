<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { TIMELINE_ZOOMS, useTaskStore } from "@/store/features/task/Task.js";
import { avatarColor, dueHint, formatDate, initials } from "@/views/pages/task/task/taskDisplay.js";

// Gantt-style timeline: tasks as bars from start to due date, grouped by project.
const taskStore = useTaskStore();
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const ROW_HEIGHT = 40;
const DAY = 24 * 60 * 60 * 1000;

const parse = (value) => {
  const [year, month, day] = String(value).slice(0, 10).split("-").map(Number);

  return new Date(year, month - 1, day);
};
const iso = (date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
const daysBetween = (from, to) => Math.round((parse(to) - parse(from)) / DAY);
const addDays = (value, days) => {
  const date = parse(value);
  date.setDate(date.getDate() + days);

  return iso(date);
};

const range = computed(() => taskStore.timelineRange);
const totalDays = computed(() => TIMELINE_ZOOMS[taskStore.timelineZoom].days);
const isWeeks = computed(() => taskStore.timelineZoom === "weeks");

const area = ref(null);
const { width: areaWidth } = useElementSize(area);
const dayWidth = computed(() => (areaWidth.value || 1) / totalDays.value);
const x = (date) => daysBetween(range.value.from, date) * dayWidth.value;

const rangeLabel = computed(() => `${formatDate(range.value.from)} – ${formatDate(range.value.to)}`);

// Header ticks: days in the weeks zoom, weeks in the months zoom.
const ticks = computed(() => {
  const step = isWeeks.value ? 1 : 7;
  const result = [];
  for (let offset = 0; offset < totalDays.value; offset += step) {
    const date = parse(addDays(range.value.from, offset));
    const isMonday = date.getDay() === 1;
    result.push({
      key: offset,
      left: offset * dayWidth.value,
      width: step * dayWidth.value,
      label: isWeeks.value ? date.getDate() : date.toLocaleDateString(undefined, { day: "numeric", month: "short" }),
      weekday: isWeeks.value ? date.toLocaleDateString(undefined, { weekday: "narrow" }) : "",
      isWeekend: isWeeks.value && [0, 6].includes(date.getDay()),
      isWeekStart: isWeeks.value ? isMonday : true,
      monthLabel: !isWeeks.value && date.getDate() <= 7 ? date.toLocaleDateString(undefined, { month: "long" }) : "",
    });
  }

  return result;
});

const todayOffset = computed(() => {
  const days = daysBetween(range.value.from, iso(new Date()));

  return days >= 0 && days < totalDays.value ? (days + 0.5) * dayWidth.value : null;
});

// Drag state: the bar being moved or resized and by how many days.
const drag = reactive({ taskId: null, mode: null, startX: 0, delta: 0, moved: false });

const spanOf = (task) => {
  let start = task.start_date ?? task.due_date;
  let end = task.due_date ?? task.start_date;
  if (drag.taskId === task.id && drag.delta) {
    if (drag.mode === "move") {
      start = addDays(start, drag.delta);
      end = addDays(end, drag.delta);
    } else {
      end = addDays(end, Math.max(drag.delta, -daysBetween(start, end)));
    }
  }

  return { start, end };
};

const barOf = (task) => {
  const { start, end } = spanOf(task);
  const left = x(start);
  const right = x(end) + dayWidth.value;
  const clippedLeft = Math.max(left, 0);
  const clippedRight = Math.min(right, areaWidth.value);

  return {
    left: clippedLeft,
    width: Math.max(clippedRight - clippedLeft, 4),
    startsBefore: left < 0,
    endsAfter: right > areaWidth.value,
    start,
    end,
  };
};

const collapsed = ref([]);
const toggleGroup = (key) => {
  collapsed.value = collapsed.value.includes(key) ? collapsed.value.filter((item) => item !== key) : [...collapsed.value, key];
};

// Rows: a header per project, then its tasks with subtasks under their parents.
const rows = computed(() => {
  const tasks = taskStore.timeline.tasks ?? [];
  const groups = new Map();
  tasks.forEach((task) => {
    const key = task.project?.id ?? "none";
    if (!groups.has(key)) groups.set(key, { key, project: task.project, tasks: [] });
    groups.get(key).tasks.push(task);
  });

  const result = [];
  groups.forEach((group) => {
    const spans = group.tasks.map(spanOf);
    const start = spans.reduce((min, span) => (span.start < min ? span.start : min), spans[0].start);
    const end = spans.reduce((max, span) => (span.end > max ? span.end : max), spans[0].end);
    result.push({ type: "group", key: `g-${group.key}`, groupKey: group.key, project: group.project, count: group.tasks.length, start, end });
    if (collapsed.value.includes(group.key)) return;

    const ids = new Set(group.tasks.map((task) => task.id));
    const childrenOf = (parentId) => group.tasks.filter((task) => task.parent_id === parentId);
    const visit = (task, level) => {
      result.push({ type: "task", key: `t-${task.id}`, task, level });
      childrenOf(task.id).forEach((child) => visit(child, level + 1));
    };
    group.tasks.filter((task) => !task.parent_id || !ids.has(task.parent_id)).forEach((task) => visit(task, 0));
  });

  return result;
});

const rowIndexOf = computed(() => new Map(rows.value.filter((row) => row.type === "task").map((row) => [row.task.id, rows.value.indexOf(row)])));

// Arrows from the end of a blocker to the start of the task it blocks.
const arrows = computed(() =>
  (taskStore.timeline.dependencies ?? [])
    .map((dependency) => {
      const fromIndex = rowIndexOf.value.get(dependency.depends_on_id);
      const toIndex = rowIndexOf.value.get(dependency.task_id);
      if (fromIndex === undefined || toIndex === undefined) return null;
      const blocker = rows.value[fromIndex].task;
      const blocked = rows.value[toIndex].task;
      const from = barOf(blocker);
      const to = barOf(blocked);
      const x1 = from.left + from.width;
      const y1 = fromIndex * ROW_HEIGHT + ROW_HEIGHT / 2;
      const x2 = to.left;
      const y2 = toIndex * ROW_HEIGHT + ROW_HEIGHT / 2;
      const late = spanOf(blocker).end >= spanOf(blocked).start;
      // Enough room: step right, then down to the task. Otherwise travel along
      // the row border so the line never crosses a bar's label.
      const path = x2 - x1 >= 20
        ? `M ${x1} ${y1} H ${x1 + 10} V ${y2} H ${x2 - 2}`
        : `M ${x1} ${y1} H ${x1 + 8} V ${y2 + (y2 > y1 ? -1 : 1) * (ROW_HEIGHT / 2)} H ${x2 - 10} V ${y2} H ${x2 - 2}`;

      return { key: `${dependency.depends_on_id}-${dependency.task_id}`, path, late };
    })
    .filter(Boolean),
);

const canReschedule = (task) => taskPermission.value?.edit && task.abilities?.manage && !task.archived_at;

const onPointerDown = (event, task, mode) => {
  if (event.button !== 0) return;
  event.stopPropagation();
  Object.assign(drag, { taskId: task.id, mode, startX: event.clientX, delta: 0, moved: false });
  event.currentTarget.setPointerCapture?.(event.pointerId);
};

const onPointerMove = (event) => {
  if (!drag.taskId) return;
  const delta = Math.round((event.clientX - drag.startX) / dayWidth.value);
  if (Math.abs(event.clientX - drag.startX) > 3) drag.moved = true;
  drag.delta = delta;
};

const onPointerUp = (task) => {
  if (drag.taskId !== task.id) return;
  const { moved, delta } = drag;
  const span = spanOf(task);
  Object.assign(drag, { taskId: null, mode: null, delta: 0, moved: false });

  if (!moved) {
    taskStore.openDrawer(task.id);

    return;
  }
  if (!delta || !canReschedule(task)) return;

  const dates = {};
  if (task.start_date) dates.start_date = span.start;
  if (task.due_date) dates.due_date = span.end;
  if (!task.start_date && !task.due_date) return;
  // Show the new dates at once; the save confirms or reloads them.
  taskStore.timeline.tasks = taskStore.timeline.tasks.map((row) => (row.id === task.id ? { ...row, ...dates } : row));
  taskStore.rescheduleTask(task, dates);
};

const barStyle = (task) => {
  const bar = barOf(task);
  const color = task.status?.color ?? "#808390";
  const isDone = task.status?.category === "done";

  return {
    left: `${bar.left}px`,
    width: `${bar.width}px`,
    background: isDone ? `${color}cc` : `${color}2e`,
    borderColor: dueHint(task)?.color === "error" ? "rgb(var(--v-theme-error))" : color,
    color: isDone ? "#fff" : "rgba(var(--v-theme-on-surface), 0.87)",
    borderTopLeftRadius: bar.startsBefore ? 0 : undefined,
    borderBottomLeftRadius: bar.startsBefore ? 0 : undefined,
    borderTopRightRadius: bar.endsAfter ? 0 : undefined,
    borderBottomRightRadius: bar.endsAfter ? 0 : undefined,
  };
};

const groupBarStyle = (row) => {
  const left = Math.max(x(row.start), 0);
  const right = Math.min(x(row.end) + dayWidth.value, areaWidth.value);

  return { left: `${left}px`, width: `${Math.max(right - left, 4)}px` };
};

const barTooltip = (task) => {
  const span = spanOf(task);

  return span.start === span.end ? formatDate(span.start) : `${formatDate(span.start)} → ${formatDate(span.end)}`;
};
</script>

<template>
  <div class="timeline" :class="{ 'is-refreshing': taskStore.isLoading }">
    <div class="d-flex flex-wrap align-center gap-2 px-4 py-3">
      <VBtnGroup density="compact" variant="outlined" divided>
        <VBtn icon="tabler-chevron-left" aria-label="Earlier" @click="taskStore.shiftTimeline(-1)" />
        <VBtn @click="taskStore.timelineToday()">Today</VBtn>
        <VBtn icon="tabler-chevron-right" aria-label="Later" @click="taskStore.shiftTimeline(1)" />
      </VBtnGroup>
      <span class="text-body-1 font-weight-medium ms-2">{{ rangeLabel }}</span>
      <VSpacer />
      <span v-if="taskStore.timeline.undated_count" class="text-body-2 text-medium-emphasis">
        <VIcon icon="tabler-calendar-off" size="16" />
        {{ taskStore.timeline.undated_count }} task{{ taskStore.timeline.undated_count === 1 ? "" : "s" }} without dates not shown
      </span>
      <VBtnGroup density="compact" variant="outlined" color="secondary" divided>
        <VBtn
          v-for="(zoom, key) in TIMELINE_ZOOMS"
          :key="key"
          :aria-pressed="taskStore.timelineZoom === key"
          :color="taskStore.timelineZoom === key ? 'primary' : 'secondary'"
          :variant="taskStore.timelineZoom === key ? 'tonal' : 'outlined'"
          @click="taskStore.setTimelineZoom(key)"
        >
          {{ zoom.title }}
        </VBtn>
      </VBtnGroup>
    </div>

    <VAlert v-if="taskStore.timeline.truncated" type="warning" variant="tonal" density="compact" class="mx-4 mb-3">
      Only the first 500 tasks are shown. Narrow the filters to see the rest.
    </VAlert>

    <div class="tl-scroll">
    <div class="tl border-t">
      <div class="tl-row tl-header">
        <div class="tl-left px-4 text-caption text-medium-emphasis font-weight-medium">TASK</div>
        <div ref="area" class="tl-right">
          <div
            v-for="tick in ticks"
            :key="tick.key"
            class="tl-tick"
            :class="{ 'is-weekend': tick.isWeekend, 'is-week-start': tick.isWeekStart }"
            :style="{ left: `${tick.left}px`, width: `${tick.width}px` }"
          >
            <span v-if="tick.monthLabel" class="tl-month">{{ tick.monthLabel }}</span>
            <span class="text-disabled">{{ tick.weekday }}</span>
            <span>{{ tick.label }}</span>
          </div>
        </div>
      </div>

      <div v-if="taskStore.isLoading && !rows.length" class="pa-4">
        <VSkeletonLoader type="list-item@6" />
      </div>

      <div v-else-if="!rows.length" class="text-center pa-10">
        <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
          <VIcon icon="tabler-timeline" size="28" />
        </VAvatar>
        <h6 class="text-h6 mb-1">Nothing scheduled in this period</h6>
        <p class="text-medium-emphasis mb-0">Tasks appear here once they have a start or due date in this range.</p>
      </div>

      <div v-else class="tl-body">
        <!-- Weekend shading, week lines and today, behind the bars -->
        <div class="tl-backdrop" :style="{ height: `${rows.length * ROW_HEIGHT}px` }">
          <template v-for="tick in ticks" :key="tick.key">
            <div v-if="tick.isWeekend" class="tl-weekend" :style="{ left: `${tick.left}px`, width: `${tick.width}px` }" />
            <div v-if="tick.isWeekStart" class="tl-line" :style="{ left: `${tick.left}px` }" />
          </template>
          <div v-if="todayOffset !== null" class="tl-today" :style="{ left: `${todayOffset}px` }" />
          <svg class="tl-arrows" :width="areaWidth" :height="rows.length * ROW_HEIGHT">
            <defs>
              <marker id="tl-arrow" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto">
                <path d="M0,0 L8,4 L0,8 z" class="tl-arrow-head" />
              </marker>
              <marker id="tl-arrow-late" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto">
                <path d="M0,0 L8,4 L0,8 z" class="tl-arrow-head tl-arrow-head--late" />
              </marker>
            </defs>
            <path
              v-for="arrow in arrows"
              :key="arrow.key"
              :d="arrow.path"
              :class="arrow.late ? 'tl-arrow-late' : 'tl-arrow'"
              fill="none"
              stroke="currentColor"
              stroke-width="1.5"
              :marker-end="arrow.late ? 'url(#tl-arrow-late)' : 'url(#tl-arrow)'"
            />
          </svg>
        </div>

        <template v-for="row in rows" :key="row.key">
          <div v-if="row.type === 'group'" class="tl-row tl-group">
            <div class="tl-left d-flex align-center gap-2 px-2">
              <IconBtn size="x-small" :aria-label="collapsed.includes(row.groupKey) ? 'Expand' : 'Collapse'" @click="toggleGroup(row.groupKey)">
                <VIcon :icon="collapsed.includes(row.groupKey) ? 'tabler-chevron-right' : 'tabler-chevron-down'" size="16" />
              </IconBtn>
              <VIcon :icon="row.project ? 'tabler-briefcase' : 'tabler-inbox'" size="16" class="text-medium-emphasis" />
              <span class="font-weight-medium text-high-emphasis text-truncate">
                {{ row.project ? `${row.project.code} · ${row.project.name}` : "No project" }}
              </span>
              <span class="text-caption text-disabled">{{ row.count }}</span>
            </div>
            <div class="tl-right">
              <div class="tl-group-bar" :style="groupBarStyle(row)" />
            </div>
          </div>

          <div v-else class="tl-row tl-task" :class="{ 'is-dragging': drag.taskId === row.task.id }">
            <div class="tl-left d-flex align-center gap-2 pe-3" :style="{ paddingInlineStart: `${16 + row.level * 18}px` }">
              <VIcon v-if="row.level" icon="tabler-corner-down-right" size="14" class="text-disabled" />
              <VIcon icon="tabler-circle-filled" :color="row.task.status?.color" size="8" />
              <a href="#" class="text-body-2 text-high-emphasis text-truncate flex-grow-1" :title="row.task.title" @click.prevent="taskStore.openDrawer(row.task.id)">
                <span class="text-medium-emphasis me-1">{{ row.task.code }}</span>{{ row.task.title }}
              </a>
              <VIcon v-if="row.task.is_blocked" icon="tabler-lock" color="warning" size="14" />
              <VAvatar v-if="row.task.assignee" :color="avatarColor(row.task.assignee.id)" variant="tonal" size="22">
                <span class="tl-initials">{{ initials(row.task.assignee.name) }}</span>
                <VTooltip activator="parent">{{ row.task.assignee.name }}</VTooltip>
              </VAvatar>
            </div>
            <div class="tl-right">
              <div
                class="tl-bar"
                :class="{ 'can-drag': canReschedule(row.task) }"
                :style="barStyle(row.task)"
                @pointerdown="canReschedule(row.task) ? onPointerDown($event, row.task, 'move') : null"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp(row.task)"
                @click="!canReschedule(row.task) && taskStore.openDrawer(row.task.id)"
              >
                <span v-if="barOf(row.task).width > 70" class="tl-bar-label">{{ row.task.title }}</span>
                <span
                  v-if="canReschedule(row.task) && row.task.start_date && row.task.due_date"
                  class="tl-resize"
                  @pointerdown="onPointerDown($event, row.task, 'resize')"
                />
                <VTooltip activator="parent" location="top" :disabled="!!drag.taskId">
                  {{ row.task.code }} · {{ barTooltip(row.task) }}
                </VTooltip>
              </div>
            </div>
          </div>
        </template>
      </div>
    </div>
    </div>
    <div class="d-flex flex-wrap gap-4 px-4 py-3 text-caption text-medium-emphasis border-t">
      <span><VIcon icon="tabler-hand-move" size="14" /> Drag a bar to move it, or its right edge to change the due date</span>
      <span><span class="legend-line legend-line--late" /> Blocker finishes after the task starts</span>
      <span><span class="legend-today" /> Today</span>
    </div>
  </div>
</template>

<style scoped>
.tl {
  --tl-left: 20rem;
  --tl-row: 40px;

  position: relative;
}

.tl-row {
  display: flex;
  block-size: var(--tl-row);
  border-block-end: 1px solid rgba(var(--v-border-color), 0.6);
}

.tl-header {
  block-size: 44px;
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.tl-left {
  overflow: hidden;
  flex: 0 0 var(--tl-left);
  align-self: stretch;
  border-inline-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  min-inline-size: 0;
}

.tl-header .tl-left {
  display: flex;
  align-items: center;
}

.tl-right {
  position: relative;
  flex: 1 1 auto;
  min-inline-size: 0;
}

.tl-tick {
  position: absolute;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  block-size: 100%;
  font-size: 0.7rem;
  line-height: 1.2;
  padding-block-end: 4px;
}

.tl-tick.is-weekend {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.tl-month {
  position: absolute;
  inset-block-start: 3px;
  inset-inline-start: 4px;
  font-weight: 600;
  white-space: nowrap;
}

.tl-body {
  position: relative;
}

.tl-backdrop {
  position: absolute;
  inset-block-start: 0;
  inset-inline: var(--tl-left) 0;
  pointer-events: none;
}

.tl-weekend {
  position: absolute;
  block-size: 100%;
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.tl-line {
  position: absolute;
  block-size: 100%;
  border-inline-start: 1px solid rgba(var(--v-border-color), 0.5);
}

.tl-today {
  position: absolute;
  z-index: 2;
  block-size: 100%;
  border-inline-start: 2px solid rgb(var(--v-theme-error));
}

.tl-arrows {
  position: absolute;
  z-index: 3;
  inset: 0;
  overflow: visible;
}

.tl-arrow {
  color: rgba(var(--v-theme-on-surface), 0.45);
}

.tl-arrow-late {
  color: rgb(var(--v-theme-error));
}

.tl-arrow-head {
  fill: rgba(var(--v-theme-on-surface), 0.45);
}

.tl-arrow-head--late {
  fill: rgb(var(--v-theme-error));
}

.tl-group {
  background: rgba(var(--v-theme-on-surface), 0.025);
}

.tl-group-bar {
  position: absolute;
  z-index: 1;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.55);
  block-size: 6px;
  inset-block-start: calc(50% - 3px);
}

.tl-task:hover {
  background: rgba(var(--v-theme-primary), 0.03);
}

.tl-bar {
  position: absolute;
  z-index: 4;
  display: flex;
  overflow: hidden;
  align-items: center;
  border: 1.5px solid;
  border-radius: 6px;
  block-size: 24px;
  cursor: pointer;
  font-size: 0.75rem;
  inset-block-start: 8px;
  padding-inline: 6px;
  touch-action: none;
  user-select: none;
}

.tl-bar.can-drag {
  cursor: grab;
}

.is-dragging .tl-bar {
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.18);
  cursor: grabbing;
}

.tl-bar-label {
  overflow: hidden;
  font-weight: 500;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl-resize {
  position: absolute;
  block-size: 100%;
  cursor: ew-resize;
  inline-size: 8px;
  inset-inline-end: 0;
}

.tl-initials {
  font-size: 0.625rem;
}

.legend-line {
  display: inline-block;
  border-block-start: 2px solid rgba(var(--v-theme-on-surface), 0.45);
  inline-size: 18px;
  margin-inline-end: 4px;
  vertical-align: middle;
}

.legend-line--late {
  border-color: rgb(var(--v-theme-error));
}

.legend-today {
  display: inline-block;
  block-size: 12px;
  border-inline-start: 2px solid rgb(var(--v-theme-error));
  margin-inline: 4px;
  vertical-align: middle;
}

.is-refreshing {
  opacity: 0.7;
  transition: opacity 0.2s ease;
}

/* Phones scroll the chart sideways instead of squeezing the days. */
.tl-scroll {
  overflow-x: auto;
}

@media (max-width: 959px) {
  .tl {
    --tl-left: 11rem;

    min-inline-size: 760px;
  }
}
</style>
