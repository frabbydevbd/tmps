<template>
  <div>
    <div>
      <v-btn @click="openDialog" class="mt-3" v-if="!customButton">
        Upload {{ name }}</v-btn
      >
      <VFileInput
        v-else
        @prepend="openDialog()"
        accept="image/png, image/gif, image/jpeg"
        label="Image"
        class="mt-4"
        @change="onFileChange"
        prepend-icon="tabler-camera"
        :id="'croppiImageId' + Math.random()"
        ref="croppiImageInput"
      />
    </div>

    <v-dialog
      v-model="imageModel"
      persistent
      class="croppie-modal"
      :width="cardWidth"
    >
      <DialogCloseBtn @click="closeDialog" />
      <v-card>
        <v-card-title>
          <span class="headline">Crop Your Image</span>
        </v-card-title>
        <v-card-text>
          <div id="croppie"></div>
          <div class="input-group">
            <div class="custom-file" v-if="!customButton">
              <VFileInput
                accept="image/png, image/gif, image/jpeg"
                label="Image"
                class="mt-4"
                @change="onFileChange"
                prepend-icon="tabler-camera"
                :id="'croppiImageId' + Math.random()"
                ref="croppiImageInput"
              />
            </div>

            <p v-if="error" class="text-error mt-2 mb-0 ml-8">{{ error }}</p>
          </div>

          <div class="text-right">
            <v-btn
              :disabled="croppieInstance == null"
              @click="cropImage"
              variant="outlined"
              class="mt-3"
              >{{ customButton ? "Update" : "Crop Image" }}
            </v-btn>
          </div>
        </v-card-text>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import Croppie from "croppie";
import "croppie/croppie.css";

export default {
  props: ["customButton", "width", "height","name",'cardWidth'],
  data() {
    return {
      error: null,
      imageModel: false,
      croppieInstance: null,
      croppedImage: null,
    };
  },

  methods: {
    openDialog() {
      this.imageModel = true;
    },

    closeDialog() {
      this.imageModel = false;
      this.resetInputField();
    },

    onFileChange(event) {
      if(!this.imageModel){
        this.imageModel = true
      }
      setTimeout(()=>{
        this.resetInputField();
        const types = ["image/png", "image/gif", "image/jpeg"];
        const file = event.target.files[0];
        if (!types.includes(file.type)) {
          return (this.error = "Invalid file format");
        }
        if (file) {
          const reader = new FileReader();
          reader.onload = (e) => {
            if (this.croppieInstance) {
              this.croppieInstance.bind({ url: e.target.result });
            } else {
              this.setUpCroppie(e.target.result);

            }
          };
          reader.readAsDataURL(file);
        }
      },250)
    },

    setUpCroppie(imageUrl) {
      this.croppieInstance = new Croppie(document.getElementById("croppie"), {
        viewport: {
          width: this.width || 300,
          height: this.height || 300,
          type: "square",
        },
        boundary: {
          width: (this.width || 300) + 50,
          height: (this.height || 300) + 50,
        },
        showZoomer: true,
      });
      this.croppieInstance.bind({
        url: imageUrl,
      });
    },

    cropImage() {
      this.croppieInstance.result("base64").then((result) => {
        this.$emit("update:modelValue", result);
        this.$emit("add", result);
        this.closeDialog();
      });
    },
    resetInputField() {
      this.error = null;
      this.croppieInstance = null;
    },
  },
};
</script>
