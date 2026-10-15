// src/utils/debounce.js

/**
 * Creates a debounced function that delays invoking `func` until after `wait` milliseconds
 * have elapsed since the last time the debounced function was invoked.
 *
 * @param {Function} func The function to debounce.
 * @param {number} wait The number of milliseconds to delay.
 * @param {Object} [options] The options object.
 * @param {boolean} [options.leading] Specify invoking on the leading edge of the timeout.
 * @param {boolean} [options.trailing] Specify invoking on the trailing edge of the timeout.
 * @returns {Function} Returns the new debounced function.
 */
export function debounce(func, wait, options = {}) {
   let timeout, lastArgs, lastThis, result;
   const { leading = false, trailing = true } = options;

   function invokeFunc() {
     result = func.apply(lastThis, lastArgs);
     lastArgs = lastThis = null;
     return result;
   }

   function leadingEdge() {
     if (leading) {
       invokeFunc();
     }
   }

   function trailingEdge() {
     if (trailing && lastArgs) {
       invokeFunc();
     }
   }

   return function (...args) {
     lastArgs = args;
     lastThis = this;

     if (!timeout) {
       leadingEdge();
     }

     clearTimeout(timeout);

     timeout = setTimeout(trailingEdge, wait);
   };
 }
