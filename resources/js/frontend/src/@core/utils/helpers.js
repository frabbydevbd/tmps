import Swal from "sweetalert2";
import { ref } from "vue";

// 👉 IsEmpty
export const isEmpty = (value) => {
  if (value === null || value === undefined || value === "") return true;

  return !!(Array.isArray(value) && value.length === 0);
};

// 👉 IsNullOrUndefined
export const isNullOrUndefined = (value) => {
  return value === null || value === undefined;
};

// 👉 IsEmptyArray
export const isEmptyArray = (arr) => {
  return Array.isArray(arr) && arr.length === 0;
};

// 👉 IsObject
export const isObject = (obj) =>
  obj !== null && !!obj && typeof obj === "object" && !Array.isArray(obj);

// 👉 IsToday
export const isToday = (date) => {
  const today = new Date();

  return (
    date.getDate() === today.getDate() &&
    date.getMonth() === today.getMonth() &&
    date.getFullYear() === today.getFullYear()
  );
};

// export const parseQueryToSearch = (search, queryString) => {
//   const query = new URLSearchParams(queryString);

//   query.forEach((value, key) => {
//     if (key.endsWith("[]")) {
//       const actualKey = key.slice(0, -2);
//       if (!Array.isArray(search[actualKey])) {
//         search[actualKey] = [];
//       }
//       search[actualKey].push(decodeURIComponent(value));
//     } else if (/^\d+$/.test(value)) {
//       search[key] = parseInt(value);
//     } else if (!isNaN(Date.parse(value))) {
//       search[key] = new Date(value);
//     } else {
//       search[key] = decodeURIComponent(value);
//     }
//   });

//   return search;
// };

export const parseQueryToSearch = (search, query_data) => {
  const query = query_data;
  for (let key in query) {
    if (!query.hasOwnProperty(key)) continue;
    const value = query[key];
    if (value[0] === "[" && value[value.length - 1] === "]") {
      try {
        search[key] = JSON.parse(value);
      } catch (error) {
        console.error("Error parsing JSON:", error);
      }
    } else if (/^\d+$/.test(value)) {
      search[key] = parseInt(value);
    } else {
      search[key] = value.toString();
    }
  }
  return search;
};

//build Query Param String
export const buildQueryParamString = (search) => {
  const queryParams = [];

  const buildParams = (prefix, value) => {
    if (value === undefined || value === null || value === "") return;

    if (Array.isArray(value)) {
      value.forEach((item, index) => {
        if (typeof item === "object") {
          buildParams(`${prefix}[${index}]`, item);
        } else {
          queryParams.push(`${prefix}[]=${encodeURIComponent(item)}`);
        }
      });
    } else if (typeof value === "object") {
      Object.keys(value).forEach((key) => {
        buildParams(`${prefix}[${key}]`, value[key]);
      });
    } else {
      queryParams.push(`${prefix}=${encodeURIComponent(value)}`);
    }
  };

  for (const key in search) {
    if (key === "isChange") continue;
    buildParams(key, search[key]);
  }

  return queryParams.length ? `?${queryParams.join("&")}` : "";
};

export const buildQueryParamStringVue = (search) => {
  let queryParams = {};
  for (let key in search) {
    if (search[key] !== null && search[key] !== "" && key != "isChange") {
      if (Array.isArray(search[key])) {
        if (search[key].length > 0) {
          if (typeof search[key][0] === "object") {
            queryParams[key] = JSON.stringify(search[key]);
          } else {
            queryParams[key] = "[" + search[key].join(",") + "]";
          }
        }
      } else {
        queryParams[key] = search[key];
      }
    }
  }
  return queryParams;
};

export const isChange = (option, oldOption) => {
  if (!Array.isArray(option)) {
    return option === oldOption;
  }

  if (option.length !== oldOption.length) {
    return false;
  }

  let shortOption = option.sort();
  let shortOldOption = oldOption.sort();
  return shortOption.every((value, index) => value === shortOldOption[index]);
};

export const succesAlert = (description, title = "Great!") => {
  Swal.fire({
    title: title,
    text: description,
    icon: "success",
    showConfirmButton: false,
    timer: 2000,
  });
};

// warning alert
export const warningAlert = (description, title = "Oops!") => {
  Swal.fire({
    title: title,
    text: description,
    icon: "warning",
    showConfirmButton: false,
    timer: 2500,
  });
};

// error alert
export const errorAlert = (description, title = "Hey!") => {
  Swal.fire({
    title: title,
    text: description,
    icon: "error",
    showConfirmButton: false,
    timer: 2500,
  });
};

export const deleteConfirmation = async ({ callback, onSuccess, data }) => {
  const result = await Swal.fire({
    title: "Are you sure?",
    text: "You won't be able to retrieve this again!",
    icon: "warning",
    confirmButtonText: "Yes, delete it!",
    cancelButtonText: "Cancel",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
    showCancelButton: true,
  });

  if (result.isConfirmed && typeof callback === "function") {
    const success = await callback();
    if (onSuccess) {
      if (
        data.meta.current_page != data.meta.last_page ||
        (data.meta.current_page > 1 && data.data.length <= 0)
      ) {
        const current_page =
          data.data.length <= 0
            ? data.meta.current_page - 1
            : data.meta.current_page;
        onSuccess(current_page);
      }
    }
  }
};

//date formate
export function getFormatDate(dateInput, options = {}) {
  const date = new Date(dateInput);

  if (isNaN(date)) {
    throw new Error("Invalid date input");
  }

  const defaultOptions = {
    includeTime: true, // Whether to include time in the format
    includeSeconds: false, // Whether to include seconds in the time format
    use24HourFormat: false, // Whether to use a 24-hour format
    fullMonthName: false, // Whether to use the full month name
    shortMonthName: true, // Whether to use the short month name
    dayLeadingZero: true, // Whether to add a leading zero to the day number
    monthLeadingZero: true, // Whether to add a leading zero to the month number
    yearDigits: 4, // Number of digits to use for the year (e.g., 2 or 4)
    separator: "-",
  };

  const config = { ...defaultOptions, ...options };

  const padZero = (num) => (num < 10 ? "0" + num : num);

  const day = config.dayLeadingZero ? padZero(date.getDate()) : date.getDate();
  const month = config.fullMonthName
    ? date.toLocaleString("default", { month: "long" })
    : config.shortMonthName
      ? date.toLocaleString("default", { month: "short" })
      : config.monthLeadingZero
        ? padZero(date.getMonth() + 1)
        : date.getMonth() + 1;
  const year = date.getFullYear().toString().slice(-config.yearDigits);

  // let formattedDate = `${day}-${month}-${year}`;
  let formattedDate = day + config.separator + month + config.separator + year;

  if (config.includeTime) {
    let hours = date.getHours();
    const minutes = padZero(date.getMinutes());
    const seconds = config.includeSeconds
      ? `:${padZero(date.getSeconds())}`
      : "";

    let period = "";
    if (!config.use24HourFormat) {
      period = hours >= 12 ? "PM" : "AM";
      hours = hours % 12 || 12; // Convert to 12-hour format
    }
    hours = padZero(hours);

    formattedDate += ` ${hours}:${minutes}${seconds} ${period}`;
  }

  return formattedDate;
}

// validate email
export function validateEmail(email) {
  const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return re.test(email);
}

// api helper

export const storeStateData = (data, newData) => {
  // if (data.meta.current_page === 1) {
  //   data.data = [newData, ...data.data];
  //   if (data.data.length > data.meta.per_page) {
  //     data.data.pop();
  //   }
  //   data.meta.from = 1;
  //   data.meta.total += 1;
  //   data.meta.to = data.meta.total;
  // } else {
  //   data.meta.total += 1;
  // }
  data.data = [newData, ...data.data];
  if (data.meta) {
    if (data.meta.current_page === 1) {
      if (data.data.length > data.meta.per_page) {
        data.data.pop();
      }
      data.meta.from = 1;
      data.meta.total += 1;
      data.meta.to = data.meta.total;
    } else {
      data.meta.total += 1;
    }
  }
};

export const getStateData = (data, newData) => {
  data.data = newData;
};

export const updateStateData = (data, newData) => {
  if (!data || !Array.isArray(data.data)) {
    return;
  }

  const index = data.data.findIndex((item) => item.id === newData.id);
  if (index !== -1) {
    data.data[index] = newData;
  }
};

export const destroyStateData = (data, id) => {
  data.data = data.data.filter((item) => item.id !== id);
  if (data.meta) {
    data.meta.total -= 1;
  } else {
    data -= 1;
  }
};

// function for making API calls
export const apiCall = async ({
  url,
  method = "GET",
  data = null,
  params = null,
  custom_alert = false,
}) => {
  const loading = ref(true);
  const errors = ref(null);
  const responseData = ref(null);
  let Url = params ? `${url}${buildQueryParamString(params)}` : url;
  try {
    const options = {
      method,
      ...(data && { body: data }),
    };
    const response = await $api(Url, options);
    responseData.value = response;
    if (!custom_alert) {
      if (method.toLowerCase() !== "get") {
        succesAlert(responseData.value.message);
      }
    }
  } catch (error) {
    if (error.response?._data.errors) {
      errors.value = error.response._data.errors;
    } else {
      errors.value = error.response?._data.message || error.message;
      errorAlert(errors.value);
    }
    errors.status = error.response.status;
  } finally {
    loading.value = false;
  }

  return {
    loading,
    errors,
    responseData,
  };
};

// convert string as sluggable
export const slugify = (text) => {
  return text
    .toString()
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9\s-]/g, "")
    .replace(/\s+/g, "-")
    .replace(/-+/g, "-");
};
