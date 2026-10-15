export function useNormalizedDate(form, fieldName) {
  return computed({
    get: () => form[fieldName] ?? null,
    set: (value) => {
      form[fieldName] = value ?? null;
    },
  });
}
