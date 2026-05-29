import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { FieldAttributes } from '@/types/forms';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { __ } from '@wordpress/i18n';

interface DimensionProps {
  id?: string;
  value: any;
  onChange: (value: any) => void;
  placeholder?: string;
  attributes?: FieldAttributes;
}

/**
 * Dimension component for handling CSS dimension values with optional global override
 * Supports values like: "16px", "2rem", "1.5em", "100%", etc.
 */
export function Dimension({ id, value, onChange, placeholder, attributes = {} }: DimensionProps) {
  const supportsGlobal = Boolean(attributes.allow_global);
  const allowShorthand = Boolean(attributes.allow_shorthand);
  const defaultGlobal = attributes.global_default ?? false;
  const globalLabel = attributes.global_label || __('Use global styles', 'supercharger');
  const globalDescription = attributes.global_description;

  // Parse the current state
  const dimensionState = (() => {
    // If value is an object with global support
    if (supportsGlobal && value && typeof value === 'object' && !Array.isArray(value)) {
      // If use_global is explicitly set, use it. Otherwise, use defaultGlobal.
      const isGlobal = typeof value.use_global === 'boolean' ? value.use_global : defaultGlobal;
      const dimensionValue =
        typeof value.value === 'string' || typeof value.value === 'number' ? String(value.value) : '';

      return {
        isGlobal,
        dimensionValue,
        raw: value,
      };
    }

    // Simple string or number value
    const dimensionValue = typeof value === 'string' || typeof value === 'number' ? String(value) : '';
    const isGlobal = supportsGlobal ? defaultGlobal : false;

    return {
      isGlobal,
      dimensionValue,
      raw: supportsGlobal ? { value: dimensionValue, use_global: isGlobal } : value ?? '',
    };
  })();

  // Update dimension value
  const setDimensionValue = (nextDimension: string) => {
    if (supportsGlobal) {
      const base =
        typeof dimensionState.raw === 'object' && dimensionState.raw !== null ? { ...dimensionState.raw } : {};
      onChange({
        ...base,
        value: nextDimension,
        use_global: false,
      });
      return;
    }

    onChange(nextDimension);
  };

  // Toggle global mode
  const handleGlobalToggle = (checked: boolean) => {
    if (!supportsGlobal) {
      return;
    }

    const base = typeof dimensionState.raw === 'object' && dimensionState.raw !== null ? { ...dimensionState.raw } : {};
    const storedValue =
      typeof base.value === 'string' || typeof base.value === 'number'
        ? String(base.value)
        : dimensionState.dimensionValue || '';

    onChange({
      ...base,
      value: storedValue,
      use_global: checked,
    });
  };

  return (
    <div className="space-y-2">
      {supportsGlobal && (
        <div className="flex items-center gap-2">
          <Tooltip>
            <TooltipTrigger asChild>
              <div className="flex items-center">
                <Switch
                  checked={dimensionState.isGlobal}
                  onCheckedChange={handleGlobalToggle}
                  aria-label={globalLabel}
                />
                <span
                  className="text-xs text-muted-foreground font-medium cursor-pointer ml-2"
                  onClick={() => handleGlobalToggle(!dimensionState.isGlobal)}
                >
                  {globalLabel}
                </span>
              </div>
            </TooltipTrigger>
            {globalDescription && (
              <TooltipContent>
                <p>{globalDescription}</p>
              </TooltipContent>
            )}
          </Tooltip>
        </div>
      )}

      {!dimensionState.isGlobal && (
        <div className="space-y-1">
          <Input
            id={id}
            type="text"
            value={dimensionState.dimensionValue}
            placeholder={placeholder}
            onChange={e => setDimensionValue(e.target.value)}
            className="font-mono text-sm"
          />
          <p className="text-xs text-gray-500">
            {allowShorthand
              ? __('Enter one or more CSS dimension values separated by spaces (e.g., 1rem 2rem, 10px 20px 10px 20px)', 'supercharger')
              : __('Enter a CSS dimension value (e.g., 16px, 2rem, 1.5em, 100%)', 'supercharger')}
          </p>
        </div>
      )}
    </div>
  );
}
