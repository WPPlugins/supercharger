/**
 * Universal types for dynamic form fields and validation
 * Used by form components that can work with any dynamic form
 */

export type FieldType =
  | 'text'
  | 'textarea'
  | 'textarea-password'
  | 'password'
  | 'email'
  | 'url'
  | 'number'
  | 'range'
  | 'range_slider'
  | 'toggle'
  | 'switch'
  | 'select'
  | 'multiselect'
  | 'radio'
  | 'checkboxes'
  | 'date'
  | 'time'
  | 'color'
  | 'dimension'
  | 'file'
  | 'image'
  | 'separator'
  | 'heading'
  | 'divider'
  | 'title'
  | 'markdown'
  | 'utilities'
  | 'preview'
  | 'typography'
  | 'custom'
  | 'fieldset'
  | 'fieldset_start'
  | 'fieldset_end'
  | 'module_stats'
  | 'cleanup_stats';

export interface TypographyValue {
  'font-family'?: string;
  variant?: string;
  subsets?: string[];
  'font-weight'?: string | number;
  'font-style'?: string;
  'font-size'?: string;
  'line-height'?: string;
  'letter-spacing'?: string;
  'text-transform'?: string;
  use_global?: boolean;
}

export interface TypographyChoices {
  variant?: string[];
  subsets?: string[];
  weights?: Array<string | number>;
  textTransform?: string[];
}

export type FieldChoices = Record<string, any> | TypographyChoices;

export interface FieldAttributes {
  min?: number | string;
  max?: number | string;
  step?: number | string;
  unit?: string;
  placeholder?: string;
  pattern?: string;
  multiple?: boolean;
  accept?: string;
  rows?: number;
  cols?: number;
  show_toggle?: boolean;
  allow_global?: boolean;
  allow_shorthand?: boolean;
  global_default?: boolean;
  global_label?: string;
  global_description?: string;
  disabled?: boolean;
  // Fieldset attributes
  className?: string;
  collapsible?: boolean;
  defaultCollapsed?: boolean;
}

export interface FieldOutputRule {
  selector?: string | string[];
  property?: string;
  variable?: string;
  unit?: string;
  value_key?: string;
  value_path?: string[];
  format?: string;
  important?: boolean;
  map?: Record<string, string>;
  load_font?: boolean;
}

export type FieldOutputConfig = FieldOutputRule | FieldOutputRule[];

export interface FieldValidation {
  required?: boolean;
  pattern?: string;
  min?: number;
  max?: number;
  message?: string;
}

export interface ConditionalRule {
  setting: string;
  operator: '==' | '!=' | '>' | '<' | '>=' | '<=' | 'contains' | 'not_contains' | 'in' | 'not_in';
  value: any;
}

export type ConditionalLogic = ConditionalRule[] | ConditionalRule[][];

export interface FieldConfig {
  type: FieldType;
  title: string;
  help?: string;
  desc?: string; // Description text shown below the field
  placeholder?: string;
  default?: any;
  default_dark?: any; // Default value for dark mode (used by color fields)
  choices?: FieldChoices;
  attributes?: FieldAttributes;
  validation?: FieldValidation;
  conditional_logic?: ConditionalLogic;
  sanitize_callback?: string | any[];
  callback?: string;
  markdown_file?: string; // Path to markdown file for 'markdown' type
  utilities_config?: string[]; // Array of utility types for 'utilities' type (e.g., ['indexing', 'generation'])
  modes?: string[]; // Array of preview modes for 'preview' type (e.g., ['real', 'design'])
  hash_bind?: boolean; // If true, changing this setting will trigger content regeneration
  output?: FieldOutputConfig;
  pro_only?: boolean; // If true, field is locked for free users (shows lock icon and is disabled)
}

/**
 * Color field value structure with dark mode support
 */
export interface ColorFieldValue {
  value: string;
  value_dark?: string;
  use_global?: boolean;
}

export interface TabConfig {
  title: string;
  description?: string;
  fields: Record<string, FieldConfig>;
}

/**
 * Generic form state type
 */
export interface FormState extends Record<string, any> {
  // Dynamic state based on form configuration
}

/**
 * Generic validation errors type
 */
export interface ValidationErrors extends Record<string, string> {
  // Field key -> error message
}

/**
 * Types for module/extension interface modal
 */
export interface InterfaceTab {
  id: string;
  label: string; // UI label for tab (kept for backend compatibility)
  description?: string;
  icon?: string;
  fields?: string[]; // optional ordering; fields themselves contain tab
  has_interactive_fields?: boolean;
  preview?: string[]; // Preview modes for this tab, e.g., ['real', 'design']
}

// FieldConfig extended with optional meta used by modal (tab/group)
export type ModalFieldConfig = FieldConfig & {
  tab?: string;
  group?: string;
};

export interface InterfaceData {
  tabs: Record<string, InterfaceTab>;
  // For interface modal, fields follow FieldConfig contract and may include meta like tab/group
  fields: Record<string, ModalFieldConfig>;
  settings: Record<string, any>;
}
