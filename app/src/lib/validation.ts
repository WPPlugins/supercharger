/**
 * Validation utilities for form fields
 */

export interface FieldValidation {
  required?: boolean;
  min?: number;
  max?: number;
  min_length?: number;
  max_length?: number;
  pattern?: string;
  email?: boolean;
  url?: boolean;
  numeric?: boolean;
  integer?: boolean;
  positive?: boolean;
  in?: any[];
  not_in?: any[];
  custom?: (value: any) => string | null;
}

/**
 * Validate a single field value against validation rules
 */
export function validateSingle(value: any, validation: FieldValidation, fieldLabel?: string): string | null {
  const label = fieldLabel || 'Field';

  // Check required
  if (validation.required) {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) {
      return `${label} is required.`;
    }
  }

  // If value is empty and not required, skip other validations
  if (!validation.required && (value === null || value === undefined || value === '')) {
    return null;
  }

  // Check email format
  if (validation.email && typeof value === 'string') {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(value)) {
      return `${label} must be a valid email address.`;
    }
  }

  // Check URL format
  if (validation.url && typeof value === 'string') {
    try {
      new URL(value);
    } catch {
      return `${label} must be a valid URL.`;
    }
  }

  // Check numeric
  if (validation.numeric && typeof value !== 'number' && isNaN(Number(value))) {
    return `${label} must be a number.`;
  }

  // Check integer
  if (validation.integer && (!Number.isInteger(Number(value)) || isNaN(Number(value)))) {
    return `${label} must be an integer.`;
  }

  // Check positive
  if (validation.positive && Number(value) <= 0) {
    return `${label} must be a positive number.`;
  }

  // Check min/max for numbers
  if (typeof value === 'number' || !isNaN(Number(value))) {
    const numValue = Number(value);

    if (validation.min !== undefined && numValue < validation.min) {
      return `${label} must be at least ${validation.min}.`;
    }

    if (validation.max !== undefined && numValue > validation.max) {
      return `${label} must be no more than ${validation.max}.`;
    }
  }

  // Check min_length/max_length for strings and arrays
  if (typeof value === 'string' || Array.isArray(value)) {
    const length = value.length;

    if (validation.min_length !== undefined && length < validation.min_length) {
      return `${label} must be at least ${validation.min_length} characters long.`;
    }

    if (validation.max_length !== undefined && length > validation.max_length) {
      return `${label} must be no more than ${validation.max_length} characters long.`;
    }
  }

  // Check pattern for strings
  if (validation.pattern && typeof value === 'string') {
    const regex = new RegExp(validation.pattern);
    if (!regex.test(value)) {
      return `${label} format is invalid.`;
    }
  }

  // Check in/not_in for arrays
  if (validation.in && !validation.in.includes(value)) {
    return `${label} must be one of: ${validation.in.join(', ')}.`;
  }

  if (validation.not_in && validation.not_in.includes(value)) {
    return `${label} cannot be one of: ${validation.not_in.join(', ')}.`;
  }

  // Check custom validation
  if (validation.custom && typeof validation.custom === 'function') {
    const customError = validation.custom(value);
    if (customError) {
      return customError;
    }
  }

  return null;
}

/**
 * Validate multiple fields at once
 */
export function validateForm(
  values: Record<string, any>,
  validationRules: Record<string, FieldValidation>,
  fieldLabels?: Record<string, string>
): Record<string, string> {
  const errors: Record<string, string> = {};

  Object.entries(validationRules).forEach(([fieldKey, validation]) => {
    const value = values[fieldKey];
    const label = fieldLabels?.[fieldKey] || fieldKey;
    const error = validateSingle(value, validation, label);

    if (error) {
      errors[fieldKey] = error;
    }
  });

  return errors;
}
