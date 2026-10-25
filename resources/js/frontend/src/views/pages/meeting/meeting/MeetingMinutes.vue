<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { MINUTES_STATUSES } from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { formatDateTime, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import Swal from "sweetalert2";

/**
 * The meeting's official record. Drafts are written here, sent for
 * approval, approved by the organizer or chair, and revised as new drafts.
 * Every submitted version stays readable.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
});

const meetingStore = useMeetingStore();
const minutes = ref(null);
const draft = reactive({ notes: "", discussion: {} });
const isSaving = ref(false);
const openVersion = ref(null);

const load = async () => {
  minutes.value = await meetingStore.fetchMinutes(props.meeting);
  Object.assign(draft, {
    notes: props.meeting.notes ?? "",
    discussion: Object.fromEntries((props.meeting.agenda ?? []).map((item) => [item.id, item.discussion ?? ""])),
  });
};
onMounted(load);
watch(() => [props.meeting.id, props.meeting.minutes_status, props.meeting.notes], load);

const abilities = computed(() => minutes.value?.abilities ?? {});
const status = computed(() => minutes.value?.status?.value ?? "draft");
const isDirty = computed(
  () =>
    (draft.notes || "") !== (props.meeting.notes || "")
    || (props.meeting.agenda ?? []).some((item) => (draft.discussion[item.id] || "") !== (item.discussion || "")),
);

const save = async () => {
  isSaving.value = true;
  try {
    const discussion = Object.fromEntries(
      (props.meeting.agenda ?? [])
        .filter((item) => (draft.discussion[item.id] || "") !== (item.discussion || ""))
        .map((item) => [item.id, draft.discussion[item.id] || null]),
    );
    minutes.value = await meetingStore.saveMinutes(props.meeting, {
      notes: draft.notes || null,
      ...(Object.keys(discussion).length ? { discussion } : {}),
      lock_version: minutes.value.lock_version,
    });
    succesAlert("Minutes saved.");
  } catch {
    await load();
  } finally {
    isSaving.value = false;
  }
};

const ask = async (title, required, placeholder) => {
  const result = await Swal.fire({
    title,
    input: "textarea",
    inputPlaceholder: placeholder,
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Confirm</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
    inputValidator: (value) => (required && !value?.trim() ? "Please write a note." : undefined),
  });

  return result.isConfirmed ? result.value?.trim() || null : undefined;
};

const act = async (action) => {
  let body = {};
  if (action === "submit") {
    if (isDirty.value) await save();
    const note = await ask("Send the minutes for approval?", false, "Anything the approver should look at (optional)");
    if (note === undefined) return;
    body = { note };
  } else if (action === "return") {
    const note = await ask("What needs to change?", true, "Explain what to fix");
    if (note === undefined) return;
    body = { note };
  } else if (action === "revise") {
    const reason = await ask("Why revise the approved minutes?", true, "The approved version stays on record");
    if (reason === undefined) return;
    body = { reason };
  }
  try {
    minutes.value = await meetingStore.minutesAction(props.meeting, action, body);
  } catch {
    // The error was shown.
  }
};

const VERSION_STATUS = { in_review: ["In review", "warning"], approved: ["Approved", "success"], returned: ["Sent back", "secondary"] };
</script>

<template>
  <VCard>
    <VCardItem class="py-3">
      <VCardTitle class="text-h6 d-flex align-center gap-2">
        Minutes
        <VChip v-if="minutes" size="small" variant="tonal" :color="MINUTES_STATUSES[status].color" :prepend-icon="MINUTES_STATUSES[status].icon">
          {{ minutes.status.label }}<template v-if="status !== 'draft' && minutes.current_version"> · v{{ minutes.current_version }}</template>
        </VChip>
      </VCardTitle>
      <VCardSubtitle>
        <template v-if="status === 'in_review'">
          Sent {{ timeAgo(minutes.submitted_at) }} by {{ minutes.submittedBy?.name }} · waiting for {{ minutes.approvers.join(" or ") }}
        </template>
        <template v-else-if="minutes?.approved_version && status === 'draft'">Revising approved v{{ minutes.approved_version }}</template>
        <template v-else-if="status === 'approved'">The official record of this meeting</template>
        <template v-else>Summary and what was said per agenda item</template>
      </VCardSubtitle>
      <template #append>
        <div class="d-flex gap-2">
          <VBtn v-if="abilities.submit" size="small" variant="tonal" prepend-icon="tabler-send" @click="act('submit')">Send for approval</VBtn>
          <VBtn v-if="abilities.return" size="small" variant="text" color="secondary" @click="act('return')">Send back</VBtn>
          <VBtn v-if="abilities.approve" size="small" color="success" prepend-icon="tabler-rosette-discount-check" @click="act('approve')">Approve</VBtn>
          <VBtn v-if="abilities.revise" size="small" variant="tonal" prepend-icon="tabler-pencil" @click="act('revise')">Revise</VBtn>
        </div>
      </template>
    </VCardItem>
    <VDivider />

    <VCardText v-if="minutes">
      <!-- Draft: editable summary and discussion -->
      <template v-if="abilities.edit">
        <AppTextarea v-model="draft.notes" label="Summary" placeholder="What was agreed and anything worth remembering…" rows="3" auto-grow />
        <div v-if="meeting.agenda?.length" class="mt-4 d-flex flex-column gap-3">
          <div class="label">Discussion per agenda item</div>
          <AppTextarea
            v-for="(item, index) in meeting.agenda"
            :key="item.id"
            v-model="draft.discussion[item.id]"
            :label="`${index + 1}. ${item.title}`"
            placeholder="What was said"
            rows="1"
            auto-grow
          />
        </div>
        <div v-if="isDirty" class="d-flex justify-end gap-2 mt-3">
          <VBtn variant="outlined" color="secondary" size="small" @click="load">Discard</VBtn>
          <VBtn size="small" :loading="isSaving" @click="save">Save draft</VBtn>
        </div>
      </template>

      <!-- Read-only record -->
      <template v-else>
        <p v-if="meeting.notes" class="text-body-1 pre-line mb-3">{{ meeting.notes }}</p>
        <p v-else class="text-body-2 text-disabled mb-3">No summary yet.</p>
        <template v-for="(item, index) in (meeting.agenda ?? []).filter((row) => row.discussion)" :key="item.id">
          <div class="text-body-2 font-weight-medium">{{ index + 1 }}. {{ item.title }}</div>
          <p class="text-body-2 text-medium-emphasis pre-line mb-2">{{ item.discussion }}</p>
        </template>
        <VAlert v-if="status === 'in_review'" type="info" variant="tonal" density="compact" class="mt-2">
          The record is frozen while it is reviewed. Decisions, risks and action items can change again once it is back in draft.
        </VAlert>
      </template>

      <!-- Versions -->
      <div v-if="minutes.versions.length" class="mt-4">
        <div class="label mb-1">Versions</div>
        <div v-for="version in minutes.versions" :key="version.version" class="version">
          <button type="button" class="version__head" @click="openVersion = openVersion === version.version ? null : version.version">
            <span class="version__no font-mono">v{{ version.version }}</span>
            <VChip size="x-small" variant="tonal" :color="VERSION_STATUS[version.status][1]">{{ VERSION_STATUS[version.status][0] }}</VChip>
            <span class="text-body-2 text-medium-emphasis flex-grow-1 text-start text-truncate">
              {{ version.submittedBy?.name }} · {{ timeAgo(version.submitted_at) }}
              <template v-if="version.decidedBy"> · {{ version.status === "approved" ? "approved" : "sent back" }} by {{ version.decidedBy.name }}</template>
              <template v-if="version.note"> · “{{ version.note }}”</template>
              <VTooltip activator="parent">{{ formatDateTime(version.submitted_at) }}</VTooltip>
            </span>
            <VIcon :icon="openVersion === version.version ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="16" />
          </button>
          <div v-if="openVersion === version.version" class="version__body text-body-2">
            <p class="pre-line mb-2">{{ version.content.summary || "No summary." }}</p>
            <template v-for="item in version.content.agenda.filter((row) => row.discussion)" :key="item.title">
              <div class="font-weight-medium">{{ item.title }}</div>
              <p class="text-medium-emphasis pre-line mb-2">{{ item.discussion }}</p>
            </template>
            <div v-if="version.content.decisions.length" class="mb-2">
              <div class="font-weight-medium">Decisions</div>
              <ul class="ps-5">
                <li v-for="decision in version.content.decisions" :key="decision.statement">{{ decision.statement }}<template v-if="decision.owner"> · {{ decision.owner.name }}</template></li>
              </ul>
            </div>
            <div v-if="version.content.risks.length" class="mb-2">
              <div class="font-weight-medium">Risks and issues</div>
              <ul class="ps-5">
                <li v-for="risk in version.content.risks" :key="risk.title">{{ risk.title }} ({{ risk.severity }})</li>
              </ul>
            </div>
            <div v-if="version.content.action_items.length">
              <div class="font-weight-medium">Action items</div>
              <ul class="ps-5">
                <li v-for="item in version.content.action_items" :key="item.title">
                  {{ item.title }}<template v-if="item.assignee"> · {{ item.assignee.name }}</template><template v-if="item.due_date"> · due {{ item.due_date }}</template>
                </li>
              </ul>
            </div>
            <div class="text-caption text-medium-emphasis mt-1">
              Attendance: {{ version.content.attendance.filter((row) => row.attendance === "attended").map((row) => row.name).join(", ") || "not recorded" }}
            </div>
          </div>
        </div>
      </div>
    </VCardText>
    <VCardText v-else>
      <VSkeletonLoader type="paragraph" />
    </VCardText>
  </VCard>
</template>

<style scoped>
.label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.pre-line {
  white-space: pre-line;
}

.version {
  border: 1px solid rgba(var(--v-border-color), 0.1);
  border-radius: 8px;
  margin-block-end: 6px;
}

.version__head {
  display: flex;
  align-items: center;
  border: 0;
  background: none;
  gap: 8px;
  inline-size: 100%;
  padding-block: 6px;
  padding-inline: 10px;
}

.version__no {
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  font-size: 12px;
  font-weight: 600;
  padding-inline: 6px;
}

.version__body {
  border-block-start: 1px solid rgba(var(--v-border-color), 0.08);
  padding-block: 8px;
  padding-inline: 12px;
}
</style>
