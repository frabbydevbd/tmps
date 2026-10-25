<script setup>
import { askSeriesScope, useMeetingStore } from "@/store/features/meeting/Meeting.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";
import {
  MEETING_TYPES,
  TIMEZONES,
  VISIBILITIES,
  availabilityBadge,
  WEEKDAY_OPTIONS,
  browserTimezone,
  dayLabel,
  durationLabel,
  localTime,
  todayKey,
  zonedParts,
  zonedToUtc,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { useDisplay } from "vuetify";

const emit = defineEmits(["saved"]);

const meetingStore = useMeetingStore();
const { smAndDown, width: viewportWidth } = useDisplay();

const isOpen = computed({
  get: () => !!meetingStore.formContext,
  set: (value) => {
    if (!value) meetingStore.closeForm();
  },
});
const editing = computed(() => meetingStore.formContext?.meeting ?? null);
const isSeries = computed(() => !!editing.value?.series_id);

const REPEATS = [
  { value: "none", title: "Does not repeat" },
  { value: "daily", title: "Daily" },
  { value: "weekly", title: "Weekly" },
  { value: "monthly", title: "Monthly" },
];
const END_TYPES = [
  { value: "never", title: "Never" },
  { value: "until", title: "On a date" },
  { value: "count", title: "After a number of meetings" },
];

const blank = () => ({
  title: "",
  type: "meeting",
  date: todayKey(),
  start_time: "10:00",
  end_time: "10:30",
  timezone: browserTimezone,
  repeat: "none",
  interval: 1,
  weekdays: [],
  end_type: "never",
  end_date: null,
  max_occurrences: 10,
  organizer_id: null,
  chair_id: null,
  required_ids: [],
  optional_ids: [],
  project_id: null,
  location: "",
  online_url: "",
  conference: "none",
  visibility: "participants",
  purpose: "",
  objectives: "",
  pre_reading: "",
  // Ask people first; calendars and the call link are set up once confirmed.
  request: true,
});
const form = reactive(blank());
const errors = ref({});
const isSaving = ref(false);
const showDetails = ref(false);
const known = ref([]);
const projects = ref([]);

// Invited people as one list; each is required or optional.
const knownById = computed(() => new Map(known.value.filter(Boolean).map((employee) => [employee.id, employee])));
const remember = (employees) => {
  const byId = new Map(known.value.filter(Boolean).map((employee) => [employee.id, employee]));
  employees.forEach((employee) => byId.set(employee.id, employee));
  known.value = [...byId.values()];
};
// People stay where they were added when switched between required and optional.
const inviteOrder = ref([]);
const invitees = computed(() => {
  const ids = [...new Set([...form.required_ids, ...form.optional_ids])];
  const position = (id) => {
    const index = inviteOrder.value.indexOf(id);

    return index === -1 ? Number.MAX_SAFE_INTEGER : index;
  };

  return ids
    .sort((a, b) => position(a) - position(b))
    .map((id) => ({ id, required: form.required_ids.includes(id), employee: knownById.value.get(id) ?? { id, name: "…" } }));
});
const takenIds = computed(() => [form.organizer_id, form.chair_id, ...form.required_ids, ...form.optional_ids].filter(Boolean));
const pickerKey = ref(0);
const addInvitee = (employees) => {
  remember(employees);
  employees.forEach((employee) => {
    if (takenIds.value.includes(employee.id)) return;
    form.required_ids = [...form.required_ids, employee.id];
    inviteOrder.value = [...inviteOrder.value, employee.id];
  });
  // A fresh picker clears its search text for the next name.
  pickerKey.value++;
};
const setRequired = (id, required) => {
  form.required_ids = required ? [...new Set([...form.required_ids, id])] : form.required_ids.filter((value) => value !== id);
  form.optional_ids = required ? form.optional_ids.filter((value) => value !== id) : [...new Set([...form.optional_ids, id])];
};
const removeInvitee = (id) => {
  form.required_ids = form.required_ids.filter((value) => value !== id);
  form.optional_ids = form.optional_ids.filter((value) => value !== id);
};
const isMe = (id) => !!me.value && id === me.value.id;
// The organizer and host always take part, so they leave the invite list.
watch(
  () => [form.organizer_id, form.chair_id],
  (ids) => ids.filter(Boolean).forEach(removeInvitee),
);
const peopleCount = computed(() => new Set(takenIds.value).size);
// Everyone the request goes to: all people except the organizer.
const askedIds = computed(() => [...new Set(takenIds.value)].filter((id) => id !== form.organizer_id));
const isRequest = computed(() => !editing.value && form.request && askedIds.value.length > 0);
const requestHint = computed(() => {
  if (!askedIds.value.length) return "Add people to send it as a request.";
  if (!form.request) return "It is scheduled now: calendars and any call link are set up right away.";
  if (askedIds.value.length === 1) {
    const name = knownById.value.get(askedIds.value[0])?.name ?? "The other person";

    return `${name} gets a request. When they accept, it is confirmed and added to both calendars with the call link. If they decline, the request closes.`;
  }

  return `${askedIds.value.length} people get a request. You see who accepts and confirm when you are ready; only then is it added to calendars and the call link made.`;
});

// Quick lengths for the end time.
const LENGTHS = [15, 30, 45, 60, 90];
const setLength = (minutes) => {
  if (form.start_time) form.end_time = addMinutes(form.start_time, minutes);
};
const showTimezone = ref(false);

// Zoom and Google Meet create the call on save; "link" takes a pasted URL.
const providers = ref([]);
// Whether saved meetings are added to every participant's Google Calendar.
const calendarSync = ref(false);
const CONFERENCE_HINTS = {
  zoom: "A Zoom meeting is created when you save and kept in step when you reschedule or cancel.",
  google_meet: "A Google Calendar event with a Meet link is created when you save; participants get the calendar invite.",
};
const conferenceOptions = computed(() => [
  { value: "none", title: "None", icon: "tabler-video-off", configured: true },
  ...providers.value.map((provider) => ({ ...provider, icon: provider.value === "zoom" ? "tabler-brand-zoom" : "tabler-brand-google" })),
  { value: "link", title: "Paste a link", icon: "tabler-link", configured: true },
]);
const defaultConference = () => providers.value.find((provider) => provider.configured)?.value ?? "none";

// Next half hour, so a new meeting does not start in the past.
const nextSlot = () => {
  const now = new Date();
  now.setMinutes(now.getMinutes() < 30 ? 30 : 60, 0, 0);
  const pad = (value) => String(value).padStart(2, "0");

  return { date: `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`, time: `${pad(now.getHours())}:${pad(now.getMinutes())}` };
};
const addMinutes = (time, minutes) => {
  const [hours, mins] = time.split(":").map(Number);
  const total = Math.min(hours * 60 + mins + minutes, 23 * 60 + 59);

  return `${String(Math.floor(total / 60)).padStart(2, "0")}:${String(total % 60).padStart(2, "0")}`;
};

// Filling the form must not trip the "keep the length" watcher below.
let isFilling = false;
const fill = () => {
  isFilling = true;
  nextTick(() => (isFilling = false));
  Object.assign(form, blank());
  errors.value = {};
  conflicts.value = [];
  const meeting = editing.value;
  if (meeting) {
    const start = zonedParts(meeting.starts_at, meeting.timezone);
    Object.assign(form, {
      title: meeting.title,
      type: meeting.type?.value ?? "meeting",
      date: start.date,
      start_time: start.time,
      end_time: localTime(meeting.ends_at, meeting.timezone),
      timezone: meeting.timezone,
      organizer_id: meeting.organizer_id,
      chair_id: meeting.chair_id,
      required_ids: meeting.participants.filter((row) => row.is_required && row.employee.id !== meeting.organizer_id && row.employee.id !== meeting.chair_id).map((row) => row.employee.id),
      optional_ids: meeting.participants.filter((row) => !row.is_required).map((row) => row.employee.id),
      project_id: meeting.project_id,
      location: meeting.location ?? "",
      online_url: meeting.conference_provider ? "" : meeting.online_url ?? "",
      conference: meeting.conference_provider ?? (meeting.online_url ? "link" : "none"),
      visibility: meeting.visibility?.value ?? "participants",
      purpose: meeting.purpose ?? "",
      objectives: meeting.objectives ?? "",
      pre_reading: meeting.pre_reading ?? "",
    });
    if (meeting.series) {
      Object.assign(form, {
        repeat: meeting.series.frequency,
        interval: meeting.series.interval,
        weekdays: meeting.series.weekdays ?? [],
        end_type: meeting.series.end_type,
        end_date: meeting.series.end_date,
        max_occurrences: meeting.series.max_occurrences ?? 10,
      });
    }
    known.value = meeting.participants.map((row) => row.employee);
    inviteOrder.value = meeting.participants.map((row) => row.employee.id);
    showDetails.value = !!(meeting.purpose || meeting.objectives || meeting.pre_reading);
  } else {
    const slot = nextSlot();
    Object.assign(
      form,
      { date: slot.date, start_time: slot.time, end_time: addMinutes(slot.time, 30), conference: defaultConference(), organizer_id: me.value?.id ?? null, chair_id: me.value?.id ?? null },
      meetingStore.formContext?.defaults ?? {},
    );
    known.value = me.value ? [me.value] : [];
    inviteOrder.value = [];
    showDetails.value = false;
  }
};

// The signed-in person organizes and hosts by default.
const me = ref(null);
const loadContext = async () => {
  if (providers.value.length) return;
  try {
    const context = (await $api("/meeting/form-context")).data ?? {};
    me.value = context.me ?? null;
    providers.value = context.conference_providers ?? [];
    calendarSync.value = !!context.google_calendar;
  } catch {
    providers.value = [];
  }
};

watch(isOpen, async (open) => {
  if (open) {
    await loadContext();
    fill();
    if (!projects.value.length) {
      $api("/project/active/projects").then((response) => (projects.value = response.data ?? [])).catch(() => {});
    }
  }
});

// Keep the length when the start moves.
// Moving the start keeps the length. Only when the start alone changed: filling
// the form sets both and must not stretch the meeting.
watch(
  () => [form.start_time, form.end_time],
  ([start, end], [previousStart, previousEnd]) => {
    if (isFilling || !start || !previousStart || !previousEnd || start === previousStart || end !== previousEnd) return;
    const length = minutesBetween(previousStart, previousEnd);
    if (length > 0) form.end_time = addMinutes(start, length);
  },
);
const minutesBetween = (from, to) => {
  const [fh, fm] = from.split(":").map(Number);
  const [th, tm] = to.split(":").map(Number);

  return th * 60 + tm - (fh * 60 + fm);
};
const duration = computed(() => (form.start_time && form.end_time ? minutesBetween(form.start_time, form.end_time) : 0));

const recurrence = computed(() =>
  form.repeat === "none"
    ? null
    : {
        frequency: form.repeat,
        interval: Number(form.interval) || 1,
        weekdays: form.repeat === "weekly" ? form.weekdays : null,
        end_type: form.end_type,
        end_date: form.end_type === "until" ? form.end_date : null,
        max_occurrences: form.end_type === "count" ? Number(form.max_occurrences) : null,
      },
);

const participants = computed(() => [
  ...form.required_ids.map((id) => ({ employee_id: id, is_required: true })),
  ...form.optional_ids.filter((id) => !form.required_ids.includes(id)).map((id) => ({ employee_id: id, is_required: false })),
]);

const schedulePayload = () => ({
  starts_at: `${form.date} ${form.start_time}`,
  ends_at: `${form.date} ${form.end_time}`,
  timezone: form.timezone,
  organizer_id: form.organizer_id || undefined,
  chair_id: form.chair_id || null,
  participants: participants.value,
});

// Overlaps, checked as the user picks people and times ---------------------
const conflicts = ref([]);
const isChecking = ref(false);
const checkConflicts = debounce(async () => {
  if (!isOpen.value || !form.date || !form.start_time || !form.end_time || duration.value <= 0) return;
  isChecking.value = true;
  try {
    conflicts.value = await meetingStore.previewConflicts({
      ...schedulePayload(),
      recurrence: editing.value && !isSeries.value ? undefined : recurrence.value ?? undefined,
      meeting_id: editing.value?.id,
      scope: isSeries.value ? "all" : "this",
    });
  } catch {
    conflicts.value = [];
  } finally {
    isChecking.value = false;
  }
}, 600);
watch(
  () => [form.date, form.start_time, form.end_time, form.timezone, form.organizer_id, form.chair_id, participants.value.length, recurrence.value],
  () => checkConflicts(),
  { deep: true },
);
const conflictLines = computed(() =>
  conflicts.value.map((conflict) => {
    const parts = zonedParts(conflict.meeting.starts_at);

    return {
      key: `${conflict.employee.id}-${conflict.meeting.starts_at}`,
      who: conflict.employee.name,
      what: conflict.meeting.title,
      when: `${dayLabel(parts.date)} ${parts.time}–${localTime(conflict.meeting.ends_at)}`,
      id: conflict.meeting.id,
    };
  }),
);

// Who is free for this slot ------------------------------------------------
// Badges in the people pickers and invite list: a meeting at that time, or how
// much of that day their open tasks already take (Team Workload's figures).
// A repeating meeting is checked for its first occurrence.
const availability = ref({});
let availabilitySlot = "";
const listedIds = ref([]);
const slotPayload = computed(() =>
  form.date && form.start_time && form.end_time && duration.value > 0
    ? {
        starts_at: `${form.date} ${form.start_time}`,
        ends_at: `${form.date} ${form.end_time}`,
        timezone: form.timezone,
        meeting_id: editing.value?.id,
      }
    : null,
);
const loadAvailability = debounce(async () => {
  const slot = slotPayload.value;
  if (!isOpen.value || !slot) {
    availability.value = {};

    return;
  }
  const key = JSON.stringify(slot);
  if (key !== availabilitySlot) {
    availability.value = {};
    availabilitySlot = key;
  }
  const ids = [...new Set([...takenIds.value, ...listedIds.value])].filter((id) => !(id in availability.value)).slice(0, 100);
  if (!ids.length) return;
  try {
    const rows = await meetingStore.fetchAvailability({ ...slot, employee_ids: ids });
    // The time may have changed while this was loading.
    if (availabilitySlot !== key) return;
    availability.value = { ...availability.value, ...Object.fromEntries(rows.map((row) => [row.employee_id, row])) };
  } catch {
    // Badges are only a hint; the form works without them.
  }
}, 400);
watch(slotPayload, () => loadAvailability(), { deep: true });
watch(() => takenIds.value.join(","), () => loadAvailability());
watch(isOpen, (open) => {
  if (!open) {
    availability.value = {};
    availabilitySlot = "";
    listedIds.value = [];
  }
});
const onPickerResults = (ids) => {
  listedIds.value = [...new Set([...listedIds.value, ...ids])].slice(-200);
  loadAvailability();
};
const availabilityBadges = computed(() =>
  Object.fromEntries(Object.entries(availability.value).map(([id, row]) => [id, availabilityBadge(row, form.timezone)])),
);
const busyInvitees = computed(() =>
  invitees.value.filter((row) => ["in_meeting", "over", "off"].includes(availability.value[row.id]?.status)).length,
);

// Saving -----------------------------------------------------------------
const submit = async () => {
  errors.value = {};
  if (!form.title.trim()) {
    errors.value = { title: ["Give the meeting a title."] };

    return;
  }
  if (duration.value <= 0) {
    errors.value = { ends_at: ["The meeting must end after it starts."] };

    return;
  }

  let scope = "this";
  if (isSeries.value) {
    scope = await askSeriesScope("Apply these changes to");
    if (!scope) return;
  }

  const payload = {
    title: form.title.trim(),
    type: form.type,
    ...schedulePayload(),
    project_id: form.project_id || null,
    location: form.location || null,
    conference_provider: ["none", "link"].includes(form.conference) ? null : form.conference,
    online_url: form.conference === "link" ? form.online_url || null : null,
    visibility: form.visibility,
    purpose: form.purpose || null,
    objectives: form.objectives || null,
    pre_reading: form.pre_reading || null,
    ...(editing.value ? { scope } : { request: isRequest.value }),
    ...(recurrence.value && (!editing.value || scope !== "this") ? { recurrence: recurrence.value } : {}),
  };

  isSaving.value = true;
  try {
    const response = await meetingStore.save(payload, editing.value);
    succesAlert(response.data.conflicts?.length ? `${response.message} Some people are busy at that time.` : response.message);
    meetingStore.closeForm();
    emit("saved", response.data);
  } catch (error) {
    if (error.status === 422) errors.value = error.data?.errors ?? {};
    const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
    if (error.status !== 422 || !firstError) errorAlert(firstError ?? error.data?.message ?? "Could not save the meeting.");
    if (error.status === 409) meetingStore.closeForm();
  } finally {
    isSaving.value = false;
  }
};

const errorFor = (...keys) => keys.map((key) => errors.value[key]?.[0]).find(Boolean);
const timePicker = { enableTime: true, noCalendar: true, dateFormat: "H:i", time_24hr: true, minuteIncrement: 5 };
// The start in the viewer's own time when the meeting uses another timezone.
const timezoneHint = computed(() => {
  if (form.timezone === browserTimezone || !form.date || !form.start_time) return null;
  const parts = zonedParts(zonedToUtc(form.date, form.start_time, form.timezone));

  return `Starts ${dayLabel(parts.date).toLowerCase()} at ${parts.time} your time (${browserTimezone})`;
});
</script>

<template>
  <VNavigationDrawer
    v-model="isOpen"
    temporary
    disable-route-watcher
    location="end"
    :width="smAndDown ? viewportWidth : 640"
    class="meeting-form"
  >
    <div class="d-flex flex-column h-100">
      <div class="d-flex align-center gap-3 px-5 py-4 border-b">
        <div class="flex-grow-1">
          <h5 class="text-h5">{{ editing ? "Edit meeting" : "Schedule a meeting" }}</h5>
          <div class="text-body-2 text-medium-emphasis">
            {{ editing ? `${editing.code}${isSeries ? " · part of a series" : ""}` : isRequest ? "People are asked first; nothing goes on calendars until it is confirmed." : "Participants get an email invitation." }}
          </div>
        </div>
        <IconBtn size="small" aria-label="Close" @click="meetingStore.closeForm()">
          <VIcon icon="tabler-x" size="20" />
        </IconBtn>
      </div>

      <VForm class="flex-grow-1 overflow-y-auto pa-5" @submit.prevent="submit">
        <div class="d-flex flex-column gap-4">
          <div class="d-flex gap-3">
            <AppTextField v-model="form.title" label="Title *" placeholder="e.g. Sprint review" autofocus class="flex-grow-1" :error-messages="errorFor('title')" />
            <AppSelect v-model="form.type" label="Type" :items="MEETING_TYPES" style="max-inline-size: 10rem" />
          </div>

          <div class="section-label">When</div>
          <VRow dense>
            <VCol cols="12" sm="5">
              <AppDateTimePicker v-model="form.date" label="Date" :config="{ dateFormat: 'Y-m-d' }" />
            </VCol>
            <VCol cols="6" sm="3">
              <AppDateTimePicker v-model="form.start_time" label="Start" :config="timePicker" :error-messages="errorFor('starts_at')" />
            </VCol>
            <VCol cols="6" sm="4">
              <AppDateTimePicker v-model="form.end_time" label="End" :config="timePicker" :error-messages="errorFor('ends_at')" />
            </VCol>
            <VCol cols="12" class="d-flex flex-wrap align-center gap-2">
              <span class="text-caption text-medium-emphasis me-1">Length</span>
              <button
                v-for="minutes in LENGTHS"
                :key="minutes"
                type="button"
                class="length-chip"
                :class="{ 'is-active': duration === minutes }"
                @click="setLength(minutes)"
              >
                {{ durationLabel(minutes) }}
              </button>
              <VSpacer />
              <button v-if="!showTimezone" type="button" class="timezone-link" @click="showTimezone = true">
                <VIcon icon="tabler-world" size="14" /> {{ form.timezone }} · Change
              </button>
            </VCol>
            <VCol v-if="showTimezone || form.timezone !== browserTimezone" cols="12">
              <AppAutocomplete v-model="form.timezone" label="Timezone" :items="TIMEZONES" density="compact" :hint="timezoneHint ?? ''" persistent-hint />
            </VCol>
          </VRow>

          <div v-if="!editing || isSeries" class="repeat-box">
            <div class="d-flex flex-wrap align-center gap-3">
              <AppSelect v-model="form.repeat" :items="REPEATS" density="compact" style="max-inline-size: 13rem" />
              <template v-if="form.repeat !== 'none'">
                <span class="text-body-2">every</span>
                <AppTextField v-model.number="form.interval" type="number" min="1" max="12" density="compact" style="max-inline-size: 5rem" />
                <span class="text-body-2">{{ { daily: "day(s)", weekly: "week(s)", monthly: "month(s)" }[form.repeat] }}</span>
              </template>
            </div>
            <template v-if="form.repeat !== 'none'">
              <div v-if="form.repeat === 'weekly'" class="d-flex flex-wrap gap-1 mt-3">
                <VChip
                  v-for="day in WEEKDAY_OPTIONS"
                  :key="day.value"
                  size="small"
                  :color="form.weekdays.includes(day.value) ? 'primary' : undefined"
                  :variant="form.weekdays.includes(day.value) ? 'flat' : 'outlined'"
                  @click="form.weekdays = form.weekdays.includes(day.value) ? form.weekdays.filter((value) => value !== day.value) : [...form.weekdays, day.value]"
                >
                  {{ day.title }}
                </VChip>
                <span v-if="!form.weekdays.length" class="text-caption text-medium-emphasis align-self-center ms-2">Same weekday as the first meeting</span>
              </div>
              <div class="d-flex flex-wrap align-center gap-3 mt-3">
                <span class="text-body-2">Ends</span>
                <AppSelect v-model="form.end_type" :items="END_TYPES" density="compact" style="max-inline-size: 15rem" />
                <AppDateTimePicker v-if="form.end_type === 'until'" v-model="form.end_date" density="compact" placeholder="End date" :config="{ dateFormat: 'Y-m-d', minDate: form.date }" :error-messages="errorFor('recurrence.end_date')" style="max-inline-size: 11rem" />
                <AppTextField v-if="form.end_type === 'count'" v-model.number="form.max_occurrences" type="number" min="1" max="200" density="compact" suffix="meetings" :error-messages="errorFor('recurrence.max_occurrences')" style="max-inline-size: 9rem" />
              </div>
              <div v-if="editing" class="text-caption text-medium-emphasis mt-2">Repeat changes apply when you save for following or all meetings.</div>
            </template>
          </div>

          <div class="section-label">People</div>
          <VAlert v-if="!editing && !me" type="info" variant="tonal" density="compact" icon="tabler-user-question" class="mb-n2">
            Your login is not linked to an employee, so you cannot organize or host by default. Choose who organizes this meeting.
          </VAlert>
          <VRow dense>
            <VCol cols="12" sm="6">
              <EmployeePicker
                v-model="form.organizer_id"
                label="Organizer"
                placeholder="Choose the organizer"
                density="compact"
                :clearable="false"
                :known="known"
                :annotations="availabilityBadges"
                :error-messages="errorFor('organizer_id')"
                @picked="remember"
                @results="onPickerResults"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <EmployeePicker
                v-model="form.chair_id"
                label="Host"
                placeholder="No separate host"
                density="compact"
                :known="known"
                :annotations="availabilityBadges"
                @picked="remember"
                @results="onPickerResults"
              />
            </VCol>
            <VCol cols="12">
              <EmployeePicker
                :key="pickerKey"
                :model-value="null"
                label="Invite people"
                placeholder="Type a name to add someone"
                density="compact"
                :clearable="false"
                :known="known"
                :exclude-ids="takenIds"
                :annotations="availabilityBadges"
                :error-messages="errorFor('participants', 'participants.0.employee_id')"
                @picked="addInvitee"
                @results="onPickerResults"
              />
            </VCol>
          </VRow>

          <p v-if="slotPayload" class="availability-note">
            <VIcon icon="tabler-info-circle" size="14" />
            Status shows who is free {{ dayLabel(form.date).toLowerCase() }} {{ form.start_time }}–{{ form.end_time }}: another meeting at that time, otherwise how much of that day their open tasks take.<template v-if="form.repeat !== 'none'"> Checked for the first occurrence.</template>
          </p>

          <div v-if="invitees.length" class="invitees">
            <div class="invitees__head">
              <span>{{ invitees.length }} invited</span>
              <span>{{ invitees.filter((row) => row.required).length }} required</span>
              <span v-if="busyInvitees" class="text-error">{{ busyInvitees }} not free</span>
            </div>
            <div v-for="row in invitees" :key="row.id" class="invitee">
              <VAvatar :color="avatarColor(row.id)" variant="tonal" size="26">
                <span class="text-caption">{{ initials(row.employee.name) }}</span>
              </VAvatar>
              <span class="invitee__name">{{ row.employee.name }}<span v-if="isMe(row.id)" class="text-medium-emphasis"> (you)</span></span>
              <VChip
                v-if="availabilityBadges[row.id]"
                size="x-small"
                variant="tonal"
                :color="availabilityBadges[row.id].color"
                :prepend-icon="availabilityBadges[row.id].icon"
                class="invitee__status"
              >
                {{ availabilityBadges[row.id].label }}
                <VTooltip activator="parent" location="top" max-width="300">{{ availabilityBadges[row.id].detail }}</VTooltip>
              </VChip>
              <div class="invitee__toggle" role="radiogroup" :aria-label="`${row.employee.name} attendance`">
                <button type="button" :class="{ 'is-active': row.required }" :aria-checked="row.required" role="radio" @click="setRequired(row.id, true)">Required</button>
                <button type="button" :class="{ 'is-active': !row.required }" :aria-checked="!row.required" role="radio" @click="setRequired(row.id, false)">Optional</button>
              </div>
              <IconBtn size="x-small" :aria-label="`Remove ${row.employee.name}`" @click="removeInvitee(row.id)">
                <VIcon icon="tabler-x" size="16" />
              </IconBtn>
            </div>
          </div>
          <p v-else class="text-caption text-medium-emphasis mb-0 mt-n2">
            Only the organizer and host so far. Add the people you want to invite.
          </p>

          <VAlert v-if="conflictLines.length" type="warning" variant="tonal" density="compact" icon="tabler-calendar-exclamation">
            <div class="font-weight-medium mb-1">
              {{ conflictLines.length }} overlap{{ conflictLines.length === 1 ? "" : "s" }} with other meetings
            </div>
            <div v-for="line in conflictLines.slice(0, 6)" :key="line.key" class="text-body-2">
              <strong>{{ line.who }}</strong> · {{ line.what }} · {{ line.when }}
            </div>
            <div v-if="conflictLines.length > 6" class="text-caption">and {{ conflictLines.length - 6 }} more</div>
          </VAlert>
          <div v-else-if="isChecking" class="text-caption text-medium-emphasis">Checking availability…</div>

          <div class="section-label">Where</div>
          <VRow dense>
            <VCol cols="12">
              <AppTextField v-model="form.location" label="Location" placeholder="Room or address" prepend-inner-icon="tabler-map-pin" :error-messages="errorFor('location')" />
            </VCol>
            <VCol cols="12" class="d-flex flex-column gap-1">
              <span class="field-label">Video call</span>
              <div class="segmented conference-choice" role="radiogroup" aria-label="Video call">
                <button
                  v-for="option in conferenceOptions"
                  :key="option.value"
                  type="button"
                  role="radio"
                  :aria-checked="form.conference === option.value"
                  :class="{ 'is-active': form.conference === option.value }"
                  :disabled="!option.configured"
                  :title="option.configured ? option.title : `${option.title} is not set up yet`"
                  @click="form.conference = option.value"
                >
                  <VIcon :icon="option.icon" size="15" class="me-1" />{{ option.title }}
                </button>
              </div>
            </VCol>
            <VCol v-if="form.conference === 'link'" cols="12">
              <AppTextField v-model="form.online_url" label="Online link" placeholder="https://…" prepend-inner-icon="tabler-video" autofocus :error-messages="errorFor('online_url')" />
            </VCol>
            <VCol v-else-if="CONFERENCE_HINTS[form.conference] || errorFor('conference_provider')" cols="12">
              <div class="conference-hint" :class="{ 'text-error': errorFor('conference_provider') }">
                <VIcon icon="tabler-info-circle" size="15" />
                <span>{{ errorFor('conference_provider') ?? (isRequest ? CONFERENCE_HINTS[form.conference].replace("when you save", "once the meeting is confirmed") : CONFERENCE_HINTS[form.conference]) }}</span>
              </div>
            </VCol>
            <VCol v-if="calendarSync && form.conference !== 'google_meet'" cols="12">
              <div class="conference-hint">
                <VIcon icon="tabler-calendar-event" size="15" />
                <span>Saved meetings go in every participant's Google Calendar, with the location and any join link.</span>
              </div>
            </VCol>
            <VCol cols="12">
              <AppAutocomplete
                v-model="form.project_id"
                label="Project"
                placeholder="Not linked to a project"
                :items="projects"
                :item-title="(project) => `${project.code} · ${project.name}`"
                item-value="id"
                clearable
                :error-messages="errorFor('project_id')"
              />
            </VCol>
          </VRow>

          <template v-if="!editing">
            <div class="section-label">How it is set up</div>
            <div class="request-choice" :class="{ 'is-on': isRequest }">
              <VSwitch v-model="form.request" color="primary" hide-details density="compact" :disabled="!askedIds.length" aria-label="Ask people to accept first" />
              <div>
                <div class="text-body-2 font-weight-medium text-high-emphasis">
                  <VIcon icon="tabler-send" size="16" class="me-1" />Ask people to accept first
                </div>
                <div class="text-caption text-medium-emphasis">{{ requestHint }}</div>
              </div>
            </div>
          </template>

          <div class="section-label">Who can see it</div>
          <VRadioGroup v-model="form.visibility" class="visibility">
            <VRadio v-for="option in VISIBILITIES" :key="option.value" :value="option.value">
              <template #label>
                <div>
                  <div class="text-body-2 font-weight-medium text-high-emphasis">
                    <VIcon :icon="option.icon" size="16" class="me-1" />{{ option.title }}
                  </div>
                  <div class="text-caption text-medium-emphasis">{{ option.subtitle }}</div>
                </div>
              </template>
            </VRadio>
          </VRadioGroup>

          <VBtn v-if="!showDetails" variant="text" size="small" prepend-icon="tabler-plus" class="align-self-start" @click="showDetails = true">
            Purpose, objectives and pre-reading
          </VBtn>
          <template v-else>
            <div class="section-label">Preparation</div>
            <AppTextarea v-model="form.purpose" label="Purpose" placeholder="Why are we meeting?" rows="2" auto-grow />
            <AppTextarea v-model="form.objectives" label="Objectives and expected outcomes" placeholder="One per line" rows="2" auto-grow />
            <AppTextarea v-model="form.pre_reading" label="Pre-reading" placeholder="Links or notes to read before the meeting" rows="2" auto-grow />
          </template>
        </div>
        <button type="submit" hidden />
      </VForm>

      <div class="d-flex align-center gap-2 px-5 py-3 border-t footer">
        <span class="text-body-2 text-medium-emphasis">
          {{ form.date ? `${dayLabel(form.date)} · ${form.start_time}–${form.end_time}` : "" }}
          <template v-if="peopleCount > 1"> · {{ peopleCount }} people</template>
        </span>
        <VSpacer />
        <VBtn variant="outlined" color="secondary" @click="meetingStore.closeForm()">Cancel</VBtn>
        <VBtn :loading="isSaving" :prepend-icon="isRequest ? 'tabler-send' : undefined" @click="submit">{{ editing ? "Save" : isRequest ? "Send request" : "Schedule" }}</VBtn>
      </div>
    </div>
  </VNavigationDrawer>
</template>

<style scoped>
.length-chip {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 999px;
  color: rgba(var(--v-theme-on-surface), 0.75);
  font-size: 12px;
  padding-block: 2px;
  padding-inline: 10px;
}

.length-chip:hover {
  border-color: rgba(var(--v-theme-primary), 0.5);
}

.length-chip.is-active {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}

.timezone-link {
  display: inline-flex;
  align-items: center;
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 12px;
  gap: 4px;
}

.timezone-link:hover {
  color: rgb(var(--v-theme-primary));
}

.invitees {
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  margin-block-start: -6px;
}

.availability-note {
  display: flex;
  align-items: flex-start;
  margin: -6px 0 0;
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11.5px;
  gap: 5px;
}

.invitee__status {
  flex: 0 0 auto;
}

.invitees__head {
  display: flex;
  justify-content: space-between;
  background: rgba(var(--v-theme-on-surface), 0.02);
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 11.5px;
  padding-block: 6px;
  padding-inline: 12px;
}

.invitee {
  display: flex;
  align-items: center;
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  gap: 10px;
  padding-block: 5px;
  padding-inline: 12px 6px;
}

.invitee__name {
  overflow: hidden;
  flex: 1;
  font-size: 13px;
  min-inline-size: 0;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.invitee__toggle {
  display: inline-flex;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
}

.invitee__toggle button {
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 11.5px;
  padding-block: 2px;
  padding-inline: 8px;
}

.invitee__toggle button.is-active {
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}

.field-label {
  color: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 13px;
  line-height: 1.2;
}

.conference-choice {
  flex-wrap: wrap;
  align-self: flex-start;
}

.conference-choice button:disabled {
  cursor: not-allowed;
  opacity: 0.45;
}

.conference-hint {
  display: flex;
  align-items: flex-start;
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 12.5px;
  gap: 6px;
}

.section-label {
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  padding-block-start: 14px;
  text-transform: uppercase;
}

.repeat-box {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.02);
  padding: 12px;
}

.visibility :deep(.v-selection-control) {
  align-items: flex-start;
  margin-block-end: 6px;
}

.footer {
  background: rgba(var(--v-theme-on-surface), 0.02);
}
.request-choice {
  display: flex;
  align-items: flex-start;
  border: 1px solid var(--wm-line);
  border-radius: 8px;
  gap: 10px;
  padding-block: 10px;
  padding-inline: 12px;
}

.request-choice.is-on {
  border-color: rgba(var(--v-theme-primary), 0.4);
  background: rgba(var(--v-theme-primary), 0.04);
}
</style>
