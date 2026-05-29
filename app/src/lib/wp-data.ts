// Centralized accessors for WP-localized admin data
// Avoids sprinkling window guards across the codebase.

// Bring the global type into scope for TS
type SuperchargerAdminData = Window['superchargerAdmin'];

export const WP_Data = ((): SuperchargerAdminData => {
  if (typeof window === 'undefined' || !window.superchargerAdmin) {
    throw new Error('superchargerAdmin is not available on window');
  }
  return window.superchargerAdmin;
})();

// Categories mapping slug => label
export const categoriesMap: Record<string, string> = WP_Data.modules?.categories || {};

// Pretty labels list with 'All' first
export const categoriesList: string[] = ['All', ...Object.values(categoriesMap)];
