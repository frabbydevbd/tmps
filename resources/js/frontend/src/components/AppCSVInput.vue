<template>
  <div>
    <VFileInput
      accept="text/csv"
      label="Select CSV File"
      @change="onFileChange"
      v-model="file_data"
      :error-messages="error"
    />
  </div>
</template>

<script>
export default {
  props: ["file", "error"],
  data() {
    return {
      file_data: null,
    };
  },
  methods: {
    onFileChange(event) {
      const file = event.target.files[0];
      if (file && file.type === "text/csv") {
        const reader = new FileReader();
        reader.onload = (e) => {
          const base64 = btoa(e.target.result);
          this.$emit("update:modelValue", base64);
        };
        reader.readAsBinaryString(file);
      } else {
        alert("Please upload a valid CSV file.");
      }
    },
  },
  watch: {
    file: function (val) {
      if (this.file == null) {
        this.file_data = null;
      }
    },
  },
};
</script>
