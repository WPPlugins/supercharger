import { useState } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { FieldRenderer } from './field-renderer';
import type { FieldsetGroup } from '@/lib/fieldset-grouper';
import type { FormState } from '@/types/forms';

interface FieldsetRendererProps {
  fieldset: FieldsetGroup;
  values: FormState;
  onChange: (fieldId: string, value: any) => void;
  validationErrors: Record<string, string>;
  moduleSlug?: string;
}

export function FieldsetRenderer({ fieldset, values, onChange, validationErrors, moduleSlug }: FieldsetRendererProps) {
  const [isCollapsed, setIsCollapsed] = useState(fieldset.defaultCollapsed || false);

  const handleToggle = () => {
    if (fieldset.collapsible) {
      setIsCollapsed(!isCollapsed);
    }
  };

  return (
    <div className={fieldset.className}>
      {fieldset.title && (
        <div className={`${fieldset.collapsible ? 'cursor-pointer select-none' : ''}`} onClick={handleToggle}>
          <div className="flex items-center justify-between">
            <div>
              <h3 className="text-base font-medium text-gray-900">{fieldset.title}</h3>
              {fieldset.help && <p className="text-sm text-gray-500 mt-1">{fieldset.help}</p>}
            </div>
            {fieldset.collapsible && (
              <div className="ml-2">
                {isCollapsed ? (
                  <ChevronRight className="h-5 w-5 text-gray-500" />
                ) : (
                  <ChevronDown className="h-5 w-5 text-gray-500" />
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {(!fieldset.collapsible || !isCollapsed) && (
        <div className="mt-4 space-y-4">
          {fieldset.fields.map(field => (
            <FieldRenderer
              key={field.id}
              fieldKey={field.id}
              config={field}
              value={values[field.id]}
              onChange={(value: any) => onChange(field.id, value)}
              settings={values}
              error={validationErrors[field.id]}
              moduleSlug={moduleSlug}
            />
          ))}
        </div>
      )}
    </div>
  );
}
