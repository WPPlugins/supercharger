import { useState, useEffect, useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import { buildFieldMapFromTabs, normalizeValuesForSave, normalizeFieldValue } from '@/lib/fields';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { SidebarTabs } from './settings/SidebarTabs';
import { FieldRenderer } from '@/components/form/field-renderer';
import { PrivacyTab } from './settings/tabs/PrivacyTab';
import { ImportExportTab } from './settings/tabs/ImportExportTab';
import { SettingsTab, SettingsState, ValidationErrors, isFixedTab } from '@/types/settings';
import { useGetSettingsQuery, useUpdateSettingsMutation } from '@/store/api/settings';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { __, sprintf } from '@wordpress/i18n';

export function Settings() {
  const [searchParams] = useSearchParams();
  const tabFromUrl = searchParams.get('tab');
  const { data: schema, isLoading } = useGetSettingsQuery();
  const [updateSettings, { isLoading: isSaving }] = useUpdateSettingsMutation();
  const [values, setValues] = useState<SettingsState>({});
  const [originalValues, setOriginalValues] = useState<SettingsState>({});
  const [activeTab, setActiveTab] = useState<SettingsTab>(tabFromUrl || '');
  const [validationErrors, setValidationErrors] = useState<ValidationErrors>({});
  const [hasChanges, setHasChanges] = useState(false);
  const [showReindexConfirm, setShowReindexConfirm] = useState(false);
  const { toast } = useToast();

  const fieldMap = useMemo(() => (schema?.fields ? buildFieldMapFromTabs(schema.fields) : null), [schema]);

  // Initialize settings and set first tab as active
  useEffect(() => {
    if (!schema) return;

    const raw = schema.values || {};
    let initial: SettingsState = {};

    if (fieldMap) {
      // Fill known fields with normalized values or defaults
      initial = Object.fromEntries(
        Object.entries(fieldMap).map(([key, meta]) => {
          const rawValue = Object.prototype.hasOwnProperty.call(raw, key) ? (raw as any)[key] : (meta as any).default;
          return [key, normalizeFieldValue(rawValue, meta as any)];
        })
      ) as SettingsState;

      // Preserve extra keys returned by backend (not present in map)
      for (const key of Object.keys(raw)) {
        if (!(key in initial)) {
          (initial as any)[key] = (raw as any)[key];
        }
      }
    } else {
      initial = raw as SettingsState;
    }

    setValues(initial);
    setOriginalValues(initial);
    setHasChanges(false);

    // Set tab from URL or first available tab as active if none selected
    if (!activeTab && schema.fields) {
      const availableTabs = Object.keys(schema.fields);
      // Use tab from URL if valid, otherwise use first tab
      if (tabFromUrl && availableTabs.includes(tabFromUrl)) {
        setActiveTab(tabFromUrl);
      } else {
        const firstTab = availableTabs[0];
        if (firstTab) setActiveTab(firstTab);
      }
    }
  }, [schema, fieldMap, tabFromUrl]);

  // Track changes in settings
  useEffect(() => {
    const changed = JSON.stringify(values) !== JSON.stringify(originalValues);
    setHasChanges(changed);
  }, [values, originalValues]);

  // Transform settings values to match expected backend types (shared util)
  const transformSettingsForSave = (v: SettingsState) => {
    if (!fieldMap) return v;
    return normalizeValuesForSave(v, fieldMap);
  };

  const performSave = async () => {
    try {
      const transformedSettings = transformSettingsForSave(values);
      const result = await updateSettings(transformedSettings).unwrap();

      // Clear any previous validation errors
      setValidationErrors({});

      // Check for validation errors in response
      if (result.validation_errors && Object.keys(result.validation_errors).length > 0) {
        setValidationErrors(result.validation_errors);

        // Auto-navigate to first tab with validation error
        const errorFieldKeys = Object.keys(result.validation_errors);
        if (errorFieldKeys.length > 0 && schema?.fields) {
          for (const [tabId, tabConfig] of Object.entries(schema.fields)) {
            const hasErrorInTab = errorFieldKeys.some(fieldKey => Object.keys(tabConfig.fields).includes(fieldKey));
            if (hasErrorInTab) {
              setActiveTab(tabId);
              break;
            }
          }
        }

        // Show warning toast for validation errors
        const errorCount = Object.keys(result.validation_errors).length;
        toast({
          title: __('Settings saved with warnings', 'supercharger'),
          /* translators: %d: number of fields with validation issues */
          description: sprintf(__('%d field(s) have validation issues. Please check highlighted fields.', 'supercharger'), errorCount),
          variant: 'warning',
        });
      } else {
        // Show success toast
        toast({
          title: __('Settings saved successfully', 'supercharger'),
          description: __('Your configuration has been updated.', 'supercharger'),
          variant: 'success',
        });

        // Update all settings on successful save
        setValues(result.values || values);
        setOriginalValues(result.values || values);
      }
    } catch (error) {
      // Clear validation errors on actual errors
      setValidationErrors({});

      toast({
        title: __('Failed to save settings', 'supercharger'),
        description: __('Please try again or check your configuration.', 'supercharger'),
        variant: 'destructive',
      });
    }
  };

  const handleSave = async () => {
    // Changing the embedding model invalidates existing embeddings (dimension
    // mismatch breaks search). Confirm the clear + re-index before saving.
    const embeddingChanged =
      originalValues.api_embedding_model !== undefined &&
      values.api_embedding_model !== originalValues.api_embedding_model;

    if (embeddingChanged) {
      setShowReindexConfirm(true);
      return;
    }

    await performSave();
  };

  const handleFieldChange = (fieldKey: string, value: any) => {
    const meta = fieldMap ? (fieldMap as any)[fieldKey] : null;
    const normalized = meta ? normalizeFieldValue(value, meta) : value;

    setValues(prev => ({
      ...prev,
      [fieldKey]: normalized,
    }));

    // Clear validation error for this field when user starts typing
    if (validationErrors[fieldKey]) {
      setValidationErrors(prev => {
        const newErrors = { ...prev };
        delete newErrors[fieldKey];
        return newErrors;
      });
    }
  };

  const handleReset = () => {
    setValues(originalValues);
    setValidationErrors({});
    toast({
      title: __('Changes reset', 'supercharger'),
      description: __('All unsaved changes have been discarded.', 'supercharger'),
      variant: 'default',
    });
  };

  const renderTabContent = () => {
    if (isFixedTab(activeTab)) {
      switch (activeTab) {
        case 'privacy':
          return <PrivacyTab settings={values} setSettings={setValues} />;
        case 'import-export':
          return <ImportExportTab />;
        default:
          return null;
      }
    }

    // Render dynamic tab
    const tabConfig = schema?.fields?.[activeTab];
    if (!tabConfig) {
      return (
        <div className="text-center py-8">
          <p className="text-gray-500">{__('Tab configuration not found.', 'supercharger')}</p>
        </div>
      );
    }

    return (
      <div className="space-y-6">
        {tabConfig.description && (
          <div>
            <p className="text-gray-600">{tabConfig.description}</p>
          </div>
        )}

        <div className="space-y-6">
          {Object.entries(tabConfig.fields).map(([fieldKey, fieldConfig]) => (
            <FieldRenderer
              key={fieldKey}
              fieldKey={fieldKey}
              config={fieldConfig}
              value={values[fieldKey]}
              onChange={value => handleFieldChange(fieldKey, value)}
              settings={values}
              error={validationErrors[fieldKey]}
              moduleSlug={undefined}
            />
          ))}
        </div>
      </div>
    );
  };

  // Prepare dynamic tabs for sidebar
  const dynamicTabs = schema?.fields
    ? Object.entries(schema.fields).map(([id, config]) => ({
        id,
        title: config.title,
        description: config.description,
      }))
    : [];

  if (isLoading) {
    return (
      <div className="page-container">
        <div className="mb-8">
          <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('Settings', 'supercharger')}</h1>
          <p className="text-gray-600">{__('Configure your Supercharger plugin', 'supercharger')}</p>
        </div>
        <div className="flex flex-col md:flex-row gap-8">
          <div className="w-full md:w-64 md:flex-shrink-0">
            <Skeleton className="h-64 w-full" />
          </div>
          <div className="flex-1 min-w-0">
            <Skeleton className="h-96 w-full" />
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="page-container">
      <div className="mb-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('Settings', 'supercharger')}</h1>
        <p className="text-gray-600">{__('Configure your Supercharger plugin', 'supercharger')}</p>
      </div>

      <div className="flex flex-col md:flex-row gap-8">
        <SidebarTabs activeTab={activeTab} onChange={setActiveTab} dynamicTabs={dynamicTabs} />

        <div className="flex-1 min-w-0">
          <Card className="p-6">
            {activeTab && (
              <>
                <div className="mb-6">
                  <h2 className="text-xl font-semibold text-gray-900">
                    {isFixedTab(activeTab)
                      ? activeTab === 'privacy'
                        ? __('Privacy', 'supercharger')
                        : __('Import/Export', 'supercharger')
                      : schema?.fields?.[activeTab]?.title || activeTab}
                  </h2>
                </div>

                {renderTabContent()}

                {!isFixedTab(activeTab) && (
                  <div className="mt-8 pt-6 border-t border-gray-200">
                    <div className="flex gap-3">
                      <Button
                        disabled={isSaving || !hasChanges}
                        onClick={handleSave}
                        className="min-w-[120px] bg-brand hover:bg-brand/90"
                      >
                        {isSaving ? __('Saving...', 'supercharger') : __('Save Changes', 'supercharger')}
                      </Button>

                      <AlertDialog>
                        <AlertDialogTrigger asChild>
                          <Button variant="outline" disabled={!hasChanges}>
                            {__('Reset Changes', 'supercharger')}
                          </Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                          <AlertDialogHeader>
                            <AlertDialogTitle>{__('Reset all changes?', 'supercharger')}</AlertDialogTitle>
                            <AlertDialogDescription>
                              {__('This action will discard all unsaved changes and restore the original settings. This cannot be undone.', 'supercharger')}
                            </AlertDialogDescription>
                          </AlertDialogHeader>
                          <AlertDialogFooter>
                            <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                            <AlertDialogAction onClick={handleReset}>{__('Reset Changes', 'supercharger')}</AlertDialogAction>
                          </AlertDialogFooter>
                        </AlertDialogContent>
                      </AlertDialog>

                      <AlertDialog open={showReindexConfirm} onOpenChange={setShowReindexConfirm}>
                        <AlertDialogContent>
                          <AlertDialogHeader>
                            <AlertDialogTitle>{__('Re-index required', 'supercharger')}</AlertDialogTitle>
                            <AlertDialogDescription>
                              {__('Changing the embedding model makes existing embeddings incompatible. Saving will clear them and re-index your content. Continue?', 'supercharger')}
                            </AlertDialogDescription>
                          </AlertDialogHeader>
                          <AlertDialogFooter>
                            <AlertDialogCancel>{__('Cancel', 'supercharger')}</AlertDialogCancel>
                            <AlertDialogAction onClick={() => { setShowReindexConfirm(false); performSave(); }}>
                              {__('Clear & re-index', 'supercharger')}
                            </AlertDialogAction>
                          </AlertDialogFooter>
                        </AlertDialogContent>
                      </AlertDialog>
                    </div>
                  </div>
                )}
              </>
            )}
          </Card>
        </div>
      </div>
    </div>
  );
}
