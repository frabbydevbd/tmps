# State with Pinia

## One Store per Feature, Actions Own the API

```js
export const useTimerStore = defineStore("TimerStore", {
  state: () => ({ timer: null, isBusy: false, isLoaded: false }),
  getters: {
    isRunningOn: (state) => (taskId) => state.timer?.task?.id === taskId,
  },
  actions: {
    async fetch() { /* $api(...) then this.set(...) */ },
    async start(task) { /* ... */ },
  },
});
```

Components call `timer.start(task)`; they never build URLs or bodies themselves. If the endpoint changes, one file changes.

## Follow the Project's Store Style

Options API (`state/getters/actions`) or setup stores — use whichever siblings use. Same for naming (`useXStore`, store id string) and whether a shared CRUD helper (e.g. `ApiCrud`) is used for search state, list fetching and delete confirmation.

## Refresh What a Change Affects

After a mutation, reload every view whose numbers it can change — and only those that are loaded.

```js
/** Everything a time change can move: the week, today's focus and the task rows. */
refreshAfterTimeChange() {
  return Promise.all([
    this.fetchOverview(),
    this.timesheet ? this.fetchTimesheet() : null,
    this.tasks ? this.fetchTasks() : null,
  ]);
},
```

Forgetting this is the most common "it saved but the screen is wrong" bug.

## Cross-Store Refresh Without Circular Imports

When store A must refresh store B and B already imports A, import lazily:

```js
const refreshAfterLog = async (taskId) => {
  const [{ useMyWorkStore }, { useTaskStore }] = await Promise.all([
    import("@/store/features/my-work/MyWork.js"),
    import("@/store/features/task/Task.js"),
  ]);
  // refresh only what is loaded
};
```

## Don't Copy Server Data Around

Keep a record in one store; other places read it through a getter or receive it as a prop. Two copies of the same task will disagree after the first edit.

## Store Server Answers As Returned

Keep the API's shape (`week.status.value`, `week.locked_until`) instead of re-mapping into a parallel structure. Derive presentation in getters or display helpers.

## Busy Flags per Action Group

`isBusy`, `isWeekBusy`, `isTimesheetLoading` — one flag per independent action so one spinner doesn't freeze unrelated buttons. Always reset in `finally`.

```js
this.isWeekBusy = true;
try {
  const response = await $api(url, { method: "POST", body });
  this.week = response.data;
  succesAlert(response.message);
} catch (error) {
  errorAlert(error.data?.message ?? "The timesheet could not be updated.");
} finally {
  this.isWeekBusy = false;
}
```

## Screen-Only State Stays Local

A one-off page (decision log, approvals list) can keep `filters`, `page`, `rows` in the component with `ref`/`reactive`. Promote to a store only when another screen needs it.
