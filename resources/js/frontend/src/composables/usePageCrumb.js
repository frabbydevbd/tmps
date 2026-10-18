// The last breadcrumb for detail pages, e.g. a project's name or a task code.
const pageCrumb = ref(null);

export const usePageCrumb = () => {
  const route = useRoute();
  const path = route.path;

  // Cleared when the page that set it is left.
  onBeforeUnmount(() => {
    if (pageCrumb.value?.path === path) pageCrumb.value = null;
  });

  return {
    setPageCrumb: (label, meta = null) => {
      pageCrumb.value = label ? { label, meta, path } : null;
    },
  };
};

export const currentPageCrumb = () => pageCrumb;
