/**
 * Shared field utilities: normalization, conditional logic, and validation
 *
 * Contract:
 * - normalizeFieldValue: coerces values to correct JS types based on FieldType
 * - normalizeValuesForSave: prepares payload for backend based on field map
 * - evaluateConditionalLogic/shouldShowField: unified visibility rules
 * - validateFieldValue: single field validation compatible with backend rules
 */

import { validateSingle } from '@/lib/validation';
import type { FieldConfig, FieldType, ConditionalLogic, TabConfig } from '@/types/forms';

export type FieldMeta = Pick<FieldConfig, 'type' | 'default' | 'validation' | 'conditional_logic'> & {
  // Accept minimal shape from other sources (e.g., module interface fields)
  label?: string;
  title?: string;
};

export type FieldMap = Record<string, FieldMeta>;

/**
 * Normalize a single field value according to its type and default
 */
export function normalizeFieldValue(value: any, meta: FieldMeta): any {
  const type: FieldType = meta.type;

  switch (type) {
    case 'toggle':
    case 'switch':
      return Boolean(value);
    case 'number':
    case 'range': {
      if (value === '' || value === null || value === undefined) return value;
      const n = Number(value);
      return Number.isFinite(n) ? n : 0;
    }
    case 'checkboxes':
    case 'multiselect':
      return Array.isArray(value) ? value : [];
    default:
      // Fallback to default if undefined
      return value === undefined ? meta.default ?? '' : value;
  }
}

/**
 * Normalize a set of values according to provided field map
 * Only normalizes keys present in the map
 */
export function normalizeValuesForSave(values: Record<string, any>, fields: FieldMap): Record<string, any> {
  const out: Record<string, any> = {};
  Object.entries(fields).forEach(([key, meta]) => {
    out[key] = normalizeFieldValue(values[key], meta);
  });
  return out;
}

/**
 * Evaluate conditional logic structure (array of rules or nested arrays for OR)
 */
export function evaluateConditionalLogic(conditions: ConditionalLogic | any, formValues: Record<string, any>): boolean {
  if (!Array.isArray(conditions)) {
    return true;
  }

  for (const condition of conditions as any[]) {
    if (Array.isArray(condition) && Array.isArray(condition[0])) {
      // Nested OR groups
      let orPass = false;
      for (const orCond of condition) {
        if (evaluateSingleCondition(orCond, formValues)) {
          orPass = true;
          break;
        }
      }
      if (!orPass) return false;
    } else {
      if (!evaluateSingleCondition(condition, formValues)) {
        return false;
      }
    }
  }

  return true;
}

export function evaluateSingleCondition(condition: any, formValues: Record<string, any>): boolean {
  const { setting, operator, value: expected } = condition || {};
  const currentValue = formValues?.[setting];

  switch (operator) {
    case '==':
      return currentValue == expected;
    case '!=':
      return currentValue != expected;
    case '>':
      return currentValue > expected;
    case '<':
      return currentValue < expected;
    case '>=':
      return currentValue >= expected;
    case '<=':
      return currentValue <= expected;
    case 'contains':
      return String(currentValue).includes(String(expected));
    case 'not_contains':
      return !String(currentValue).includes(String(expected));
    case 'in':
      return Array.isArray(expected) && expected.includes(currentValue);
    case 'not_in':
      return Array.isArray(expected) && !expected.includes(currentValue);
    default:
      return true;
  }
}

/**
 * Decide if a field should be shown, supporting both conditional and conditional_logic
 */
export function shouldShowField(
  field: { conditional?: ConditionalLogic; conditional_logic?: ConditionalLogic } | FieldMeta,
  values: Record<string, any>
): boolean {
  const cond = (field as any).conditional || (field as any).conditional_logic;
  if (!cond) return true;
  return evaluateConditionalLogic(cond, values);
}

/**
 * Wrapper to validate a single field using shared validation
 * Automatically adds validation for dimension and color field types
 */
export function validateFieldValue(
  value: any,
  validation: FieldMeta['validation'],
  label?: string,
  fieldType?: FieldType,
  attributes?: { allow_shorthand?: boolean; [key: string]: any }
): string | null {
  // Auto-validate dimension fields even without explicit validation config
  if (fieldType === 'dimension') {
    // Extract actual value if it's an object with use_global support
    let dimensionValue = value;
    if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
      // Skip validation if using global styles
      if (value.use_global) {
        return null;
      }
      dimensionValue = value.value;
    }

    // Skip empty values (handled by required validation if needed)
    if (dimensionValue === '' || dimensionValue === null || dimensionValue === undefined) {
      if (validation?.required) {
        return `${label || 'Field'} is required.`;
      }
      return null;
    }

    // Validate dimension format
    const singleDimension = /^-?\d+\.?\d*(px|rem|em|%|vh|vw|vmin|vmax|ch|ex)?$/i;
    const dimensionStr = String(dimensionValue).trim();
    const isValid = attributes?.allow_shorthand
      ? dimensionStr.split(/\s+/).every(part => singleDimension.test(part))
      : singleDimension.test(dimensionStr);
    if (!isValid) {
      return validation?.message || `${label || 'Field'} must be a valid dimension (e.g., 16px, 2rem, 1.5em, 100%).`;
    }
  }

  // Auto-validate color fields even without explicit validation config
  if (fieldType === 'color') {
    // Extract actual value if it's an object with use_global support
    let colorValue = value;
    if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
      // Skip validation if using global styles
      if (value.use_global) {
        return null;
      }
      colorValue = value.value;
    }

    // Skip empty values (handled by required validation if needed)
    if (colorValue === '' || colorValue === null || colorValue === undefined) {
      if (validation?.required) {
        return `${label || 'Field'} is required.`;
      }
      return null;
    }

    // Validate color format: hex (#fff, #ffffff, #ffffffff), rgb(), rgba()
    const colorStr = String(colorValue).trim();
    const hexPattern = /^#([A-Fa-f0-9]{3,4}|[A-Fa-f0-9]{6}|[A-Fa-f0-9]{8})$/;
    const rgbPattern = /^rgba?\s*\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*[\d.]+)?\s*\)$/i;

    if (!hexPattern.test(colorStr) && !rgbPattern.test(colorStr)) {
      return validation?.message || `${label || 'Field'} must be a valid color (e.g., #ffffff, rgb(255,255,255), rgba(255,255,255,0.5)).`;
    }
  }

  // Run explicit validation rules if provided
  if (!validation) return null;
  return validateSingle(value, validation as any, label);
}

/**
 * Build a flat field map from Settings tabs config
 */
export function buildFieldMapFromTabs(tabs: Record<string, TabConfig>): FieldMap {
  const map: FieldMap = {};
  Object.values(tabs).forEach(tab => {
    Object.entries(tab.fields).forEach(([key, cfg]) => {
      map[key] = {
        type: cfg.type,
        default: cfg.default,
        validation: cfg.validation,
        conditional_logic: cfg.conditional_logic,
        title: cfg.title,
      };
    });
  });
  return map;
}

/**
 * Build a flat field map from a flat fields record (e.g., module interface fields)
 */
export function buildFieldMapFromFields(
  fields: Record<string, Pick<FieldConfig, 'type' | 'default' | 'validation' | 'conditional_logic' | 'title'>>
): FieldMap {
  const map: FieldMap = {};
  Object.entries(fields).forEach(([key, cfg]) => {
    map[key] = {
      type: cfg.type,
      default: cfg.default,
      validation: cfg.validation,
      conditional_logic: cfg.conditional_logic,
      title: cfg.title,
    };
  });
  return map;
}
