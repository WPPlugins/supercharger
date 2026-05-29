// Universal field renderer for dynamic settings forms
import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Checkbox } from '@/components/ui/checkbox';
import { Separator } from '@/components/ui/separator';
import { Button } from '@/components/ui/button';
import { Eye, EyeOff, RefreshCcw, Info, Sun, Moon } from 'lucide-react';
import { LockClosedIcon } from '@heroicons/react/24/outline';
import { FieldConfig, FormState } from '@/types/forms';
import { evaluateConditionalLogic } from '@/lib/fields';
import { useUpgradeAction } from '@/lib/upgrade';
import { CustomFieldRenderer } from './custom-field-renderer';
import { MarkdownFieldRenderer } from './markdown-field-renderer';
import { UtilitiesFieldRenderer } from './utilities-field-renderer';
import { ModuleStatsFieldRenderer } from './module-stats-field-renderer';
import { CleanupStatsFieldRenderer } from './cleanup-stats-field-renderer';
import { Typography } from './typography';
import { Dimension } from './dimension';
import { Slider } from '@/components/ui/slider';
import { ColorPicker } from '@/components/ui/color-picker';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useGetConfigQuery } from '@/store/api/config';

interface FieldRendererProps {
  fieldKey: string;
  config: FieldConfig;
  value: any;
  onChange: (value: any) => void;
  settings: FormState;
  error?: string;
  moduleSlug?: string;
}

export function FieldRenderer({ fieldKey, config, value, onChange, settings, error, moduleSlug }: FieldRendererProps) {
  const [showPassword, setShowPassword] = useState<Record<string, boolean>>({});
  const { data: appConfig } = useGetConfigQuery();
  const handleUpgrade = useUpgradeAction();

  // Toggle password visibility for specific field
  const togglePasswordVisibility = (key: string) => {
    setShowPassword(prev => ({
      ...prev,
      [key]: !prev[key],
    }));
  };

  // Check conditional logic
  if (config.conditional_logic && !evaluateConditionalLogic(config.conditional_logic, settings)) {
    return null;
  }

  const { type, title, help, desc, placeholder, choices, attributes = {} } = config;

  // Check if field is locked for free users
  const isProOnly = config.pro_only === true;
  const isProUser = appConfig?.license === 'pro';
  const isLocked = isProOnly && !isProUser;

  // Visual-only elements
  if (type === 'separator') {
    return (
      <div className="my-6">
        <Separator />
        {title && <h3 className="text-lg font-medium text-gray-900 mt-4">{title}</h3>}
      </div>
    );
  }

  if (type === 'heading' || type === 'title') {
    return (
      <div className="mb-4">
        <h3 className="text-lg font-medium text-gray-900">{title}</h3>
        {help && <p className="text-sm text-gray-500 mt-1">{help}</p>}
      </div>
    );
  }

  if (type === 'divider') {
    return <Separator className="my-6" />;
  }

  // Fieldset markers (handled by parent container)
  if (type === 'fieldset_start' || type === 'fieldset_end') {
    return null;
  }

  // Form fields
  const fieldId = `field-${fieldKey}`;

  return (
    <div className="space-y-2">
      {title && (
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-1.5">
            <Label htmlFor={fieldId} className={`text-sm font-medium ${error ? 'text-red-700' : ''}`}>
              {title}
              {config.validation?.required && <span className="text-red-500 ml-1">*</span>}

              {help && (
                <Tooltip>
                  <TooltipTrigger asChild>
                    <button type="button" className="text-muted-foreground hover:text-foreground transition-colors">
                      <Info className="h-3.5 w-3.5" />
                    </button>
                  </TooltipTrigger>
                  <TooltipContent>
                    <p>{help}</p>
                  </TooltipContent>
                </Tooltip>
              )}
            </Label>
            {config.hash_bind && (
              <TooltipProvider>
                <Tooltip>
                  <TooltipTrigger asChild>
                    <RefreshCcw className="h-3.5 w-3.5 text-brand-600 cursor-help" />
                  </TooltipTrigger>
                  <TooltipContent>
                    <p className="text-xs">{__('Changing this setting will trigger content regeneration', 'supercharger')}</p>
                  </TooltipContent>
                </Tooltip>
              </TooltipProvider>
            )}
            {isLocked && (
              <Tooltip>
                <TooltipTrigger asChild>
                  <span
                    role="button"
                    tabIndex={0}
                    onClick={handleUpgrade}
                    onKeyDown={e => {
                      if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleUpgrade();
                      }
                    }}
                    className="inline-flex items-center cursor-pointer"
                    aria-label={__('PRO feature — upgrade to unlock', 'supercharger')}
                  >
                    <LockClosedIcon className="h-3.5 w-3.5 text-muted-foreground hover:text-foreground transition-colors" />
                  </span>
                </TooltipTrigger>
                <TooltipContent>
                  <p className="text-xs">{__('PRO feature — click to upgrade', 'supercharger')}</p>
                </TooltipContent>
              </Tooltip>
            )}
          </div>
          {(type === 'password' || type === 'textarea-password') && attributes.show_toggle && (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => togglePasswordVisibility(fieldKey)}
              className="h-auto p-1 hover:bg-gray-100"
              aria-label={showPassword[fieldKey] ? __('Hide password', 'supercharger') : __('Show password', 'supercharger')}
            >
              {showPassword[fieldKey] ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
            </Button>
          )}
        </div>
      )}

      <div className="space-y-1">
        {renderField()}
        {desc && !error && <p className="text-xs text-muted-foreground mt-1.5">{desc}</p>}
        {error && <p className="text-xs text-red-600 font-medium">{error}</p>}
      </div>
    </div>
  );

  function renderField() {
    const commonProps = {
      id: fieldId,
      ...attributes,
      disabled: isLocked || attributes.disabled,
    };

    const errorClassName = error ? 'border-red-500 focus:border-red-500 focus:ring-red-500' : '';
    const lockedClassName = isLocked ? 'opacity-60 cursor-not-allowed' : '';

    switch (type) {
      case 'text':
      case 'email':
      case 'url':
        return (
          <Input
            {...commonProps}
            type={type}
            value={value || ''}
            placeholder={placeholder}
            onChange={e => onChange(e.target.value)}
            className={`${errorClassName} ${lockedClassName}`}
          />
        );

      case 'password':
        return (
          <Input
            {...commonProps}
            type={showPassword[fieldKey] && attributes.show_toggle ? 'text' : 'password'}
            value={value || ''}
            placeholder={placeholder}
            onChange={e => onChange(e.target.value)}
            className={`${errorClassName} ${lockedClassName}`}
          />
        );

      case 'number':
        return (
          <Input
            {...commonProps}
            type="number"
            value={value ?? ''}
            placeholder={placeholder}
            className={`${errorClassName} ${lockedClassName}`}
            onChange={e => {
              const val = e.target.value;
              if (val === '') {
                onChange('');
              } else {
                const numValue = Number(val);
                if (!isNaN(numValue)) {
                  onChange(numValue);
                }
              }
            }}
          />
        );

      case 'range':
        return (
          <div className={`space-y-2 ${lockedClassName}`}>
            <input
              {...commonProps}
              type="range"
              value={value ?? attributes.min ?? 0}
              min={attributes.min ?? 0}
              max={attributes.max ?? 100}
              step={attributes.step ?? 1}
              onChange={e => onChange(Number(e.target.value))}
              className="w-full h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer slider"
            />
            <div className="flex justify-between text-sm text-gray-500">
              <span>{attributes.min ?? 0}</span>
              <span className="font-medium">{value ?? attributes.min ?? 0}</span>
              <span>{attributes.max ?? 100}</span>
            </div>
          </div>
        );

      case 'range_slider': {
        const minVal = Number(attributes.min ?? 1);
        const maxVal = Number(attributes.max ?? 10);
        const stepVal = Number(attributes.step ?? 1);
        const rangeValue = Array.isArray(value) ? value.map(Number) : [minVal, maxVal];
        const unit = attributes.unit || '';
        return (
          <div className={`space-y-3 ${lockedClassName}`}>
            <Slider
              id={fieldId}
              value={rangeValue}
              min={minVal}
              max={maxVal}
              step={stepVal}
              onValueChange={onChange}
              disabled={isLocked}
            />
            <div className="flex justify-between text-sm text-muted-foreground">
              <span>{minVal}</span>
              <span className="font-medium text-foreground">
                {rangeValue[0]} – {rangeValue[1]}{unit ? ` ${unit}` : ''}
              </span>
              <span>{maxVal}</span>
            </div>
          </div>
        );
      }

      case 'textarea':
        return (
          <Textarea
            {...commonProps}
            value={value || ''}
            placeholder={placeholder}
            onChange={e => onChange(e.target.value)}
            rows={attributes.rows || 4}
            className={`${errorClassName} ${lockedClassName}`}
          />
        );

      case 'textarea-password':
        return (
          <Textarea
            {...commonProps}
            value={value || ''}
            placeholder={placeholder}
            onChange={e => onChange(e.target.value)}
            rows={attributes.rows || 3}
            className={`${errorClassName} ${lockedClassName} font-mono tracking-wider`}
            style={
              !showPassword[fieldKey] && attributes.show_toggle
                ? {
                    ...({
                      WebkitTextSecurity: 'disc',
                      textSecurity: 'disc',
                    } as React.CSSProperties),
                  }
                : undefined
            }
          />
        );

      case 'toggle':
      case 'switch':
        return (
          <div className={`flex items-center space-x-2 ${lockedClassName}`}>
            <Switch
              {...commonProps}
              checked={Boolean(value)}
              onCheckedChange={checked => {
                if (!isLocked) onChange(checked);
              }}
            />
          </div>
        );

      case 'select': {
        // For locked pro_only fields, force display the first option (usually 'none')
        const displayValue = isLocked ? (choices ? Object.keys(choices)[0] : '') : value || '';
        return (
          <Select value={displayValue} onValueChange={onChange} disabled={isLocked}>
            <SelectTrigger className={`${errorClassName} ${lockedClassName}`}>
              <SelectValue placeholder={placeholder || __('Select an option', 'supercharger')} />
            </SelectTrigger>
            <SelectContent>
              {choices &&
                Object.entries(choices).map(([optionValue, optionLabel]) => (
                  <SelectItem key={optionValue} value={optionValue}>
                    {String(optionLabel)}
                  </SelectItem>
                ))}
            </SelectContent>
          </Select>
        );
      }

      case 'radio':
        return (
          <RadioGroup
            value={value || ''}
            onValueChange={v => !isLocked && onChange(v)}
            disabled={isLocked}
            className={`space-y-2 ${error ? 'opacity-60' : ''} ${lockedClassName}`}
          >
            {choices &&
              Object.entries(choices).map(([optionValue, optionLabel]) => (
                <div key={optionValue} className="flex items-center space-x-2">
                  <RadioGroupItem value={optionValue} id={`${fieldId}-${optionValue}`} disabled={isLocked} />
                  <Label htmlFor={`${fieldId}-${optionValue}`} className={`font-normal ${error ? 'text-red-700' : ''}`}>
                    {String(optionLabel)}
                  </Label>
                </div>
              ))}
          </RadioGroup>
        );

      case 'checkboxes': {
        const currentValues = Array.isArray(value) ? value : [];
        return (
          <div className={`space-y-2 ${error ? 'opacity-60' : ''} ${lockedClassName}`}>
            {choices &&
              Object.entries(choices).map(([optionValue, optionLabel]) => (
                <div key={optionValue} className="flex items-center space-x-2">
                  <Checkbox
                    id={`${fieldId}-${optionValue}`}
                    checked={currentValues.includes(optionValue)}
                    disabled={isLocked}
                    onCheckedChange={checked => {
                      if (isLocked) return;
                      if (checked) {
                        onChange([...currentValues, optionValue]);
                      } else {
                        onChange(currentValues.filter(v => v !== optionValue));
                      }
                    }}
                  />
                  <Label htmlFor={`${fieldId}-${optionValue}`} className={`font-normal ${error ? 'text-red-700' : ''}`}>
                    {String(optionLabel)}
                  </Label>
                </div>
              ))}
          </div>
        );
      }

      case 'multiselect': {
        const selectedValues = Array.isArray(value) ? value : [];
        return (
          <div className={`space-y-2 ${lockedClassName}`}>
            <div className="text-sm text-gray-600">{__('Select multiple options (hold Ctrl/Cmd to select multiple):', 'supercharger')}</div>
            <select
              {...commonProps}
              multiple
              value={selectedValues}
              onChange={e => {
                const values = Array.from(e.target.selectedOptions, option => option.value);
                onChange(values);
              }}
              className={`min-h-[100px] w-full rounded-md border bg-background px-3 py-2 text-sm ring-offset-background file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ${
                error ? 'border-red-500 focus-visible:ring-red-500' : 'border-input focus-visible:ring-ring'
              }`}
            >
              {choices &&
                Object.entries(choices).map(([optionValue, optionLabel]) => (
                  <option key={optionValue} value={optionValue}>
                    {String(optionLabel)}
                  </option>
                ))}
            </select>
          </div>
        );
      }

      case 'date':
        return (
          <Input
            {...commonProps}
            type="date"
            value={value || ''}
            onChange={e => onChange(e.target.value)}
            className={`${errorClassName} ${lockedClassName}`}
          />
        );

      case 'time':
        return (
          <Input
            {...commonProps}
            type="time"
            value={value || ''}
            onChange={e => onChange(e.target.value)}
            className={`${errorClassName} ${lockedClassName}`}
          />
        );

      case 'color': {
        const supportsGlobal = Boolean(attributes.allow_global);
        const defaultGlobal = attributes.global_default ?? false;
        const globalLabel = attributes.global_label || __('Use global styles', 'supercharger');
        const globalDescription = attributes.global_description;

        // Dark mode state - track which mode is being edited
        const [colorMode, setColorMode] = useState<'light' | 'dark'>('light');

        const colorState = (() => {
          if (supportsGlobal && value && typeof value === 'object' && !Array.isArray(value)) {
            const rawValue = typeof value.value === 'string' ? value.value : '';
            const rawValueDark = typeof value.value_dark === 'string' ? value.value_dark : '';
            // If use_global is explicitly set, use it. Otherwise, use defaultGlobal.
            const isGlobal = typeof value.use_global === 'boolean' ? value.use_global : defaultGlobal;

            return {
              isGlobal,
              colorValue: rawValue,
              colorValueDark: rawValueDark,
              raw: value,
            };
          }

          const colorValue = typeof value === 'string' ? value : '';
          const isGlobal = supportsGlobal ? defaultGlobal : false;

          return {
            isGlobal,
            colorValue,
            colorValueDark: '',
            raw: supportsGlobal ? { value: colorValue, value_dark: '', use_global: isGlobal } : value ?? '',
          };
        })();

        const setColorValue = (nextColor: string, mode: 'light' | 'dark' = 'light') => {
          if (supportsGlobal) {
            const base = typeof colorState.raw === 'object' && colorState.raw !== null ? colorState.raw : {};
            if (mode === 'dark') {
              onChange({
                ...base,
                value_dark: nextColor,
                use_global: false,
              });
            } else {
              onChange({
                ...base,
                value: nextColor,
                use_global: false,
              });
            }
            return;
          }

          onChange(nextColor);
        };

        const handleGlobalToggle = (checked: boolean) => {
          if (!supportsGlobal) {
            return;
          }

          const base = typeof colorState.raw === 'object' && colorState.raw !== null ? { ...colorState.raw } : {};
          const storedValue = typeof base.value === 'string' ? base.value : colorState.colorValue || '#000000';

          onChange({
            ...base,
            value: storedValue,
            use_global: checked,
          });
        };

        const currentColorValue = colorMode === 'dark' ? colorState.colorValueDark : colorState.colorValue;

        return (
          <div className="space-y-2">
            {supportsGlobal && (
              <div className="flex items-center gap-2">
                <Tooltip>
                  <TooltipTrigger asChild>
                    <div className="flex items-center">
                      <Switch
                        checked={colorState.isGlobal}
                        onCheckedChange={handleGlobalToggle}
                        aria-label={globalLabel}
                      />
                      <span
                        className="text-xs text-muted-foreground font-medium cursor-pointer ml-2"
                        onClick={() => handleGlobalToggle(!colorState.isGlobal)}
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

            {!colorState.isGlobal && (
              <div className="space-y-2">
                <div className="flex items-center gap-2">
                  <ColorPicker
                    value={currentColorValue || ''}
                    onChange={nextColor => setColorValue(nextColor, colorMode)}
                    disabled={isLocked}
                    className={`flex-1 ${errorClassName}`}
                    placeholder={placeholder || '#000000'}
                  />
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <button
                        type="button"
                        onClick={() => isProUser && setColorMode(colorMode === 'light' ? 'dark' : 'light')}
                        disabled={!isProUser}
                        className={`p-2 rounded-md border transition-colors ${
                          !isProUser
                            ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed opacity-60'
                            : colorMode === 'dark'
                              ? 'bg-slate-800 text-yellow-400 border-slate-700'
                              : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                        }`}
                        aria-label={!isProUser ? __('PRO feature', 'supercharger') : colorMode === 'light' ? __('Switch to dark mode color', 'supercharger') : __('Switch to light mode color', 'supercharger')}
                      >
                        {colorMode === 'light' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                      </button>
                    </TooltipTrigger>
                    <TooltipContent>
                      <p>{!isProUser ? __('PRO feature', 'supercharger') : colorMode === 'light' ? __('Set dark mode color', 'supercharger') : __('Set light mode color', 'supercharger')}</p>
                    </TooltipContent>
                  </Tooltip>
                </div>
                {colorMode === 'dark' && (
                  <p className="text-xs text-muted-foreground">
                    {__('Editing dark mode color. Click the moon icon to return to light mode.', 'supercharger')}
                  </p>
                )}
              </div>
            )}
          </div>
        );
      }

      case 'file':
      case 'image':
        return (
          <Input
            {...commonProps}
            type="file"
            accept={attributes.accept || (type === 'image' ? 'image/*' : undefined)}
            onChange={e => {
              const file = e.target.files?.[0];
              if (file) {
                // In a real implementation, you'd upload the file and get a URL
                onChange(file.name);
              }
            }}
            className={errorClassName}
          />
        );

      case 'typography':
        return (
          <Typography
            id={fieldId}
            value={value}
            onChange={onChange}
            placeholder={placeholder}
            choices={choices}
            attributes={attributes}
          />
        );

      case 'dimension':
        return (
          <Dimension
            id={fieldId}
            value={value}
            onChange={onChange}
            placeholder={attributes.placeholder || placeholder}
            attributes={attributes}
          />
        );

      case 'custom':
        return <CustomFieldRenderer fieldKey={fieldKey} config={config} moduleSlug={moduleSlug} />;

      case 'markdown':
        return <MarkdownFieldRenderer fieldKey={fieldKey} config={config} moduleSlug={moduleSlug} />;

      case 'utilities':
        if (!moduleSlug) {
          return <div className="text-sm text-yellow-600">Utilities field requires moduleSlug context.</div>;
        }
        return <UtilitiesFieldRenderer config={config} moduleSlug={moduleSlug} />;

      case 'module_stats':
        if (!moduleSlug) {
          return <div className="text-sm text-yellow-600">Module stats field requires moduleSlug context.</div>;
        }
        return <ModuleStatsFieldRenderer moduleSlug={moduleSlug} />;

      case 'cleanup_stats':
        return <CleanupStatsFieldRenderer />;

      default:
        return <div className="text-sm text-gray-500 italic">{__('Unsupported field type:', 'supercharger')} {type}</div>;
    }
  }
}
