<script setup>
defineProps({
  user: {
    type: Object,
    required: true,
  },
  time: {
    type: [String, Date],
    default: null,
  },
  avatarSize: {
    type: [Number, String],
    default: 40,
  },
});

const avatarText = (name = "") =>
  name
    .split(" ")
    .map((word) => word[0])
    .join("")
    .toUpperCase();

const hasTimeComponent = (value) => {
  const str = String(value);
  return /[T ]\d{2}:\d{2}/.test(str);
};

const formatTimeValue = (value) =>
  getFormatDate(value, { includeTime: hasTimeComponent(value) });
</script>

<template>
  <div class="d-flex align-center mt-2 mb-2">
    <RouterLink
      v-if="user?.id"
      :to="`/employee/view/${user.id}`"
      class="avatar-link me-3"
    >
      <VAvatar
        :size="avatarSize"
        :color="user?.image || user?.name ? 'success' : ''"
      >
        <VImg v-if="user?.image" :src="user.image" />
        <span v-else>
          {{ avatarText(user?.name) }}
        </span>
      </VAvatar>
    </RouterLink>
    <VAvatar
      v-else
      :size="avatarSize"
      :color="user?.image || user?.name ? 'success' : ''"
      class="me-3"
    >
      <VImg v-if="user?.image" :src="user.image" />
      <span v-else>
        {{ avatarText(user?.name) }}
      </span>
    </VAvatar>

    <div class="d-flex flex-column">
      <h6 class="text-base font-weight-medium">
        <RouterLink
          v-if="user?.id"
          :to="`/employee/employee/${user.id}`"
          class="text-high-emphasis name-link"
        >
          {{ user?.name }}
          <span v-if="user?.code" class="text-sm text-medium-emphasis">
            ({{ user.code }})
          </span>
        </RouterLink>
        <span v-else
          >{{ user?.name }}
          <span v-if="user?.code" class="text-sm text-medium-emphasis">
            ({{ user.code }})
          </span>
        </span>
      </h6>
      <span class="text-sm text-medium-emphasis" v-if="user?.phone">
        {{ user.phone }}
      </span>
      <span class="text-sm text-medium-emphasis" v-if="user?.email">
        {{ user.email }}
      </span>

      <span class="text-sm text-medium-emphasis" v-if="time">
        <b>Time :</b> {{ formatTimeValue(time) }}
      </span>
    </div>
  </div>
</template>

<style scoped>
.name-link {
  text-decoration: none;
}

.name-link:hover {
  text-decoration: underline;
}

.avatar-link {
  display: inline-flex;
  cursor: pointer;
}
</style>
