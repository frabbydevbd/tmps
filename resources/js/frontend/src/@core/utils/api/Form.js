import Errors from "./Errors";
import { deepCopy } from "./util";

class Form {
  /**
   * Create a new form instance.
   *
   * @param {Object} data
   */
  constructor(data = {}) {
    this.busy = false;
    this.successful = false;
    this.errors = new Errors();
    this.originalData = deepCopy(data);

    Object.assign(this, data);
  }

  /**
   * Fill form data.
   *
   * @param {Object} data
   */
  fill(data) {
    this.keys().forEach((key) => {
      this[key] = data[key];
    });
  }

  /**
   * Get the form data.
   *
   * @return {Object}
   */
  data() {
    return this.keys().reduce(
      (data, key) => ({ ...data, [key]: this[key] }),
      {}
    );
  }

  /**
   * Set formData.
   *
   * @return {Array}
   */
  formData(method = null) {
    const formData = new FormData();

    let data = this.data();

    for (const key in data) {
      if (
        data[key] !== undefined &&
        data[key] !== null &&
        key !== "is_active"
      ) {
        formData.append(key, data[key]);
      }
    }

    if (data.hasOwnProperty("is_active")) {
      formData.append("is_active", data.is_active === true ? 1 : 0);
    }

    if (method == "patch" || method == "put") {
      formData.append("_method", "PUT");
    }
    return formData;
  }

  /**
   * Get the form data keys.
   *
   * @return {Array}
   */
  keys() {
    return Object.keys(this).filter((key) => !Form.ignore.includes(key));
  }

  /**
   * Start processing the form.
   */
  startProcessing() {
    this.errors.clear();
    this.busy = true;
    this.successful = false;
  }

  /**
   * Finish processing the form.
   */
  finishProcessing() {
    this.busy = false;
    this.successful = true;
  }

  /**
   * Reset the form fields.
   */
  reset() {
    Object.keys(this)
      .filter((key) => !Form.ignore.includes(key))
      .forEach((key) => {
        this[key] = deepCopy(this.originalData[key]);
      });
      this.errors.clear();
  }

  /**
   * Submit the form via a GET request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  get(url, config = {}) {
    return this.submit("get", url, config);
  }

  /**
   * Submit the form via a GET request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  edit(url, config = {}) {
    return this.submit("get", url, config, "edit");
  }

  /**
   * Submit the form via a POST request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  post(url, config = {}) {
    return this.submit("post", url, config);
  }

  /**
   * Submit the form via a PATCH request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  patch(url, config = {}) {
    return this.submit("patch", url, config);
  }

  /**
   * Submit the form via a PUT request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  put(url, config = {}) {
    return this.submit("put", url, config);
  }

  /**
   * Submit the form via a DELETE request.
   *
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  delete(url, config = {}) {
    return this.submit("delete", url, config);
  }

  /**
   * Handle the response actions: reset, show success message, and fill data for edit type.
   *
   * @param {Object} response - The API response.
   * @param {Object} config - Configuration object.
   * @param {String|null} type - The type of submission (e.g., "edit").
   */
  handleResponse(response, config, type) {
    if (config.clean) this.reset();

    if (config.showMessage) {
      succesAlert(
        config.hasOwnProperty("message")
          ? config.message
          : response[
              config.hasOwnProperty("messageKey")
                ? config.messageKey
                : "message"
            ]
      );
    }
    if (type === "edit") this.fill(response.data);

    if (config.hasOwnProperty("data")) {
      if (config.method == "post") {
        storeStateData(config.data, response.data);
      } else if (config.method == "delete") {
        destroyStateData(config.data, response.data.id);
      } else {
        updateStateData(config.data, response.data);
      }
    }
  }

  /**
   * Submit the form data via an HTTP request.
   *
   * @param  {String} method (get, post, patch, put)
   * @param  {String} url
   * @param  {Object} config (axios config)
   * @return {Promise}
   */
  submit(method, url, config = {}, type = null) {
    this.startProcessing();

    const isFormData = config.isFormData;
    const data =
      method === ("get" || config.payload == "none")
        ? ""
        : isFormData
        ? this.formData(method)
        : this.data();

    return new Promise(async (resolve, reject) => {
      try {
        // Set options based on method and data
        const options = {
          method: method != "get" && isFormData ? "POST" : method,
          ...(method !== "get" && { body: data }), // Use FormData or plain data
          headers: {
            ...config.headers,
            ...(isFormData ? {} : { "Content-Type": "application/json" }),
          },
          ...config,
        };

        // Make the API request using the $api instance
        const response = await $api(url, options);

        // Handle the response
        this.handleResponse(response, { ...config, method: method }, type);

        this.finishProcessing();
        resolve({ data: response });
      } catch (error) {
        this.busy = false;

        if (error.status !== 422 && config.errorHide !== true) {
          errorAlert(error.data?.message || "An error occurred.");
        }

        if (error) {
          this.errors.set(this.extractErrors(error));
        }

        reject(error);
      }
    });
  }

  /**
   * Extract the errors from the response object.
   *
   * @param  {Object} response
   * @return {Object}
   */
  extractErrors(response) {
    if (!response.data || typeof response.data !== "object") {
      return { error: Form.errorMessage };
    }

    if (response.data.errors) {
      return { ...response.data.errors };
    }

    if (response.data.message) {
      return { error: response.data.message };
    }

    return { ...response.data };
  }

  /**
   * Get a named route.
   *
   * @param  {String} name
   * @return {Object} parameters
   * @return {String}
   */
  route(name, parameters = {}) {
    let url = name;

    if (Form.routes.hasOwnProperty(name)) {
      url = decodeURI(Form.routes[name]);
    }

    if (typeof parameters !== "object") {
      parameters = { id: parameters };
    }

    Object.keys(parameters).forEach((key) => {
      url = url.replace(`{${key}}`, parameters[key]);
    });

    return url;
  }

  /**
   * Clear errors on keydown.
   *
   * @param {KeyboardEvent} event
   */
  onKeydown(event) {
    if (event.target.name) {
      this.errors.clear(event.target.name);
    }
  }
}

Form.routes = {};
Form.errorMessage = "Something went wrong. Please try again.";
Form.ignore = ["busy", "successful", "errors", "originalData"];

export default Form;
