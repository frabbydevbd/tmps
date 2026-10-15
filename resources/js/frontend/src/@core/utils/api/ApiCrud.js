import Form from "./Form";
import { deepCopy } from "./util";
import Swal from "sweetalert2";
import { router } from "@/plugins/1.router";
class ApiCrud {
  /**
   * Create a new form instance.
   *
   * @param {Object} data
   */
  constructor(search = {}) {
    this.originalData = deepCopy(search);
    this.search = search;
  }

  form(data) {
    return new Form(data);
  }

  async delete(url, config = {}) {
    const result = await Swal.fire({
      title: "Are you sure?",
      text: "You won't be able to retrieve this again!",
      icon: "warning",
      confirmButtonText: "<span style='color: #ffffff'>Yes, delete it!</span>",
      cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
      confirmButtonColor: "#3085d6",
      cancelButtonColor: "#d33",
      showCancelButton: true,
    });

    if (result.isConfirmed) {
      const form = new Form();
      return form.submit("delete", url, config);
    }
  }

  areObjectsDifferent(obj1, obj2) {
    return Object.keys(obj1).some(
      (key) => obj1[key] !== obj2[key] && !["page", "paginate"].includes(key),
    );
  }

  isDataExists(obj, ignoredKeys = []) {
    return Object.keys(obj).some(
      (key) =>
        !ignoredKeys.includes(key) &&
        obj[key] !== null &&
        obj[key] !== undefined &&
        obj[key] !== "",
    );
  }

  checkMethod(data, method) {
    let total = data.meta?.total ?? 0;
    let per_page = data.meta?.per_page ?? 0;
    let last_page = data.meta?.last_page ?? 0;
    let current_page = data.meta?.current_page ?? 0;
    let currentLength = data.data?.length ?? 0;
    if (method == "store") {
      return (
        total == per_page + 1 ||
        (per_page != currentLength && total > per_page) ||
        current_page != 1
      );
    }

    if (method == "delete") {
      if (
        (current_page == last_page || current_page > last_page) &&
        currentLength == 0 &&
        this.search.page > 1
      ) {
        this.search.page = this.search.page - 1;
      }
      return (currentLength == 0 && total > 0) || current_page != last_page;
    }

    return false;
  }

  all(url, data = {}, isMethod = null, config = {}) {
    if (
      isMethod == null ||
      this.isDataExists(this.search, ["page", "paginate"]) ||
      this.checkMethod(data, isMethod)
    ) {
      if (config?.isRouterReplace) {
        router.replace({
          query: buildQueryParamStringVue(this.search),
        });
      }

      let Url = this.search
        ? `${url}${buildQueryParamString(this.search)}`
        : url;
      const form = new Form();
      return form.get(Url);
    }
    return Promise.resolve({ data });
  }

  reset() {
    for (const key in this.search) {
      this.search[key] = this.originalData[key];
    }
  }

  show(url, config = {}) {
    const form = new Form();
    return form.get(url, config);
  }

  get(url, data = {}, config = {}) {
    let Url = `${url}${buildQueryParamString(data)}`;
    const form = new Form();
    return form.get(Url, config);
  }
}
export default ApiCrud;
