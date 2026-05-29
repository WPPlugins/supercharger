/**
 * Types specific to the main plugin settings page
 * These are used only by the main settings UI and related components
 */

import type { FormState, ValidationErrors as BaseValidationErrors, TabConfig } from './forms';

/**
 * Plugin settings state - extends FormState for type safety
 */
export interface SettingsState extends FormState {
  // Plugin-specific settings structure
}

/**
 * Plugin settings validation errors
 */
export interface ValidationErrors extends BaseValidationErrors {
  // Plugin-specific error handling if needed
}

/**
 * Plugin settings configuration
 */
export interface SettingsConfig {
  fields: Record<string, TabConfig>;
  values: Record<string, any>;
}

/**
 * Tab IDs that are auto-generated from backend
 */
export type SettingsTab = string;

/**
 * Fixed tabs that are handled specially in the settings page
 */
export const FIXED_TABS = ['privacy', 'import-export'] as const;

export type FixedTab = (typeof FIXED_TABS)[number];

export const isFixedTab = (tab: string): tab is FixedTab => {
  return FIXED_TABS.includes(tab as FixedTab);
};

/**
 * Default empty settings state
 */
export const defaultSettings: SettingsState = {};
