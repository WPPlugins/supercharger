import type { ModalFieldConfig } from '@/types/forms';

export interface FieldWithId extends ModalFieldConfig {
  id: string;
}

export interface FieldsetGroup {
  type: 'fieldset';
  id: string;
  title?: string;
  help?: string;
  className?: string;
  collapsible?: boolean;
  defaultCollapsed?: boolean;
  fields: FieldWithId[];
}

export type GroupedField = FieldWithId | FieldsetGroup;

/**
 * Groups fields by fieldset_start/fieldset_end markers
 */
export function groupFieldsByFieldset(fields: FieldWithId[]): GroupedField[] {
  const result: GroupedField[] = [];
  let currentFieldset: FieldsetGroup | null = null;
  let fieldsetStartId: string | null = null;

  for (const field of fields) {
    if (field.type === 'fieldset_start') {
      // Start a new fieldset
      fieldsetStartId = field.id;
      currentFieldset = {
        type: 'fieldset',
        id: field.id,
        title: field.title,
        help: field.help,
        className: `${field.attributes?.className || 'rounded-md border p-4 bg-background'} break-inside-avoid`,
        collapsible: field.attributes?.collapsible,
        defaultCollapsed: field.attributes?.defaultCollapsed,
        fields: [],
      };
    } else if (field.type === 'fieldset_end') {
      // End the current fieldset
      if (currentFieldset) {
        result.push(currentFieldset);
        currentFieldset = null;
        fieldsetStartId = null;
      }
    } else {
      // Regular field
      if (currentFieldset) {
        // Add to current fieldset
        currentFieldset.fields.push(field);
      } else {
        // Add as standalone field
        result.push(field);
      }
    }
  }

  // If fieldset wasn't closed, add it anyway
  if (currentFieldset) {
    console.warn(`Fieldset started at "${fieldsetStartId}" was not closed properly`);
    result.push(currentFieldset);
  }

  return result;
}

/**
 * Check if a grouped item is a fieldset
 */
export function isFieldset(item: GroupedField): item is FieldsetGroup {
  return 'type' in item && item.type === 'fieldset';
}
