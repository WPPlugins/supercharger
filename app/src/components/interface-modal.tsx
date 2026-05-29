import { useState, useEffect, useMemo } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Badge } from '@/components/ui/badge';
import { Loader2, Settings, Save } from 'lucide-react';
import { FieldRenderer } from '@/components/form/field-renderer';
import { FieldsetRenderer } from '@/components/form/fieldset-renderer';
import { DesignPreview } from '@/components/preview/design-preview';
import { groupFieldsByFieldset, isFieldset } from '@/lib/fieldset-grouper';
import {
  shouldShowField as shouldShow,
  validateFieldValue,
  normalizeFieldValue,
  normalizeValuesForSave,
  buildFieldMapFromFields,
} from '@/lib/fields';
import type { InterfaceData } from '@/types/forms';
import { useToast } from '@/components/ui/use-toast';
import { cn } from '@/lib/utils';
import { WP_Data } from '@/lib/wp-data';
import { useProcess } from '@/contexts/ProcessContext';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { useDispatch } from 'react-redux';
import { contentGenerationApi } from '@/store/api/contentGeneration';
import { indexingApi } from '@/store/api/indexing';

// API utilities
const apiRequest = async (url: string, options: RequestInit = {}) => {
  const response = await fetch(url, {
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': WP_Data.nonce || '',
    },
    ...options,
  });

  if (!response.ok) {
    const errorData = await response.json().catch(() => ({ message: 'Network error' }));
    throw new Error(errorData.message || `HTTP ${response.status}`);
  }

  return response.json();
};

// Types centralized in '@/types/forms'

interface InterfaceModalProps {
  isOpen: boolean;
  onClose: () => void;
  type: 'module' | 'extension';
  slug: string;
  name: string;
}

export function InterfaceModal({ isOpen, onClose, type, slug, name }: InterfaceModalProps) {
  const { hasActiveProcess, stopAllProcesses } = useProcess();
  const dispatch = useDispatch();
  const [isLoading, setIsLoading] = useState(false);
  const [savingTab, setSavingTab] = useState<string | null>(null);
  const [schema, setSchema] = useState<InterfaceData | null>(null);
  const [values, setValues] = useState<Record<string, any>>({});
  const [originalValues, setOriginalValues] = useState<Record<string, any>>({});
  const [validationErrors, setValidationErrors] = useState<Record<string, string>>({});
  const [activeTab, setActiveTab] = useState<string>('');
  const [hasChanges, setHasChanges] = useState(false);
  const [tabChanges, setTabChanges] = useState<Record<string, Record<string, any>>>({});
  const [showProcessDialog, setShowProcessDialog] = useState(false);
  const [activePreviewMode, setActivePreviewMode] = useState<'design' | 'real'>('design');
  const [isInitialRender, setIsInitialRender] = useState(true);
  const { toast } = useToast();

  const fieldMap = useMemo(() => (schema?.fields ? buildFieldMapFromFields(schema.fields) : null), [schema]);

  // Load settings when modal opens, reset state when closes
  useEffect(() => {
    if (isOpen && slug) {
      loadSettings();
      // Enable transitions after a short delay (after first render)
      const timer = setTimeout(() => setIsInitialRender(false), 100);
      return () => clearTimeout(timer);
    } else {
      // Reset states when modal closes
      setActivePreviewMode('design');
      setActiveTab('');
      setIsInitialRender(true);
    }
  }, [isOpen, slug, type]);

  // Check for changes and track per-tab changes
  useEffect(() => {
    const changed = JSON.stringify(values) !== JSON.stringify(originalValues);
    setHasChanges(changed);

    // Track changes per tab
    if (schema?.tabs && schema?.fields) {
      const newTabChanges: Record<string, Record<string, any>> = {};

      Object.keys(schema.tabs).forEach(tabId => {
        const tabFieldChanges: Record<string, any> = {};

        // Find fields that belong to this tab
        Object.entries(schema.fields).forEach(([fieldId, fieldConfig]) => {
          if (fieldConfig.tab === tabId && values[fieldId] !== originalValues[fieldId]) {
            tabFieldChanges[fieldId] = values[fieldId];
          }
        });

        if (Object.keys(tabFieldChanges).length > 0) {
          newTabChanges[tabId] = tabFieldChanges;
        }
      });

      setTabChanges(newTabChanges);
    }
  }, [values, originalValues, schema]);

  // Set active tab when data loads
  useEffect(() => {
    if (schema?.tabs && Object.keys(schema.tabs).length > 0) {
      const firstTabId = Object.keys(schema.tabs)[0];
      setActiveTab(firstTabId);
    }
  }, [schema]);

  // Remove focus styles from close button
  useEffect(() => {
    if (isOpen) {
      const style = document.createElement('style');
      style.textContent = `
        [data-slot="dialog-close"]:focus {
          outline: none !important;
          box-shadow: none !important;
          ring: none !important;
        }
        [data-slot="dialog-close"] {
          outline: none !important;
        }
      `;
      document.head.appendChild(style);

      return () => {
        document.head.removeChild(style);
      };
    }
  }, [isOpen]);

  // Calculate modal width based on active tab and preview mode (in pixels for smooth transition)
  const modalMaxWidth = useMemo(() => {
    if (!schema?.tabs || !activeTab) return 1000;

    const currentTab = schema.tabs[activeTab];
    const hasPreview = currentTab?.preview && currentTab.preview.length > 0;

    if (!hasPreview) {
      return 1000; // No preview - narrow modal
    }

    // Width depends on currently active preview mode
    return activePreviewMode === 'real' ? 1800 : 1200;
  }, [schema, activeTab, activePreviewMode]);

  const loadSettings = async () => {
    setIsLoading(true);
    try {
      const baseUrl = WP_Data.apiUrl || '/wp-json/supercharger/v1/';
      const endpoint = `${baseUrl}${type}s/${slug}/interface`;
      const data = await apiRequest(endpoint);

      if (data.success) {
        const payload = data.data as InterfaceData;
        setSchema(payload);

        // Initialize form data with current settings or defaults (normalized)
        const currentSettings = payload.settings || {};
        const initialFormData: Record<string, any> = {};
        Object.entries(payload.fields || {}).forEach(([fieldKey, field]) => {
          const rawValue = Object.prototype.hasOwnProperty.call(currentSettings, fieldKey)
            ? currentSettings[fieldKey]
            : field.default;
          // Pass meta directly (FieldConfig is compatible with FieldMeta requirements)
          initialFormData[fieldKey] = normalizeFieldValue(rawValue, field as any);
        });

        setValues(initialFormData);
        setOriginalValues(initialFormData);
        setValidationErrors({});
      } else {
        throw new Error(data.message || `Failed to load ${type} settings`);
      }
    } catch (error) {
      console.error(`Error loading ${type} settings:`, error);
      toast({
        title: __('Error', 'supercharger'),
        /* translators: %1$s: settings type name (e.g. module name), %2$s: error message */
        description: sprintf(__('Failed to load %1$s settings: %2$s', 'supercharger'), type, error instanceof Error ? error.message : __('Unknown error occurred', 'supercharger')),
        variant: 'destructive',
      });
      onClose();
    } finally {
      setIsLoading(false);
    }
  };

  const handleFieldChange = (fieldKey: string, value: any) => {
    const meta = fieldMap ? (fieldMap as any)[fieldKey] : null;
    const normalized = meta ? normalizeFieldValue(value, meta as any) : value;

    setValues(prev => ({
      ...prev,
      [fieldKey]: normalized,
    }));

    // Clear validation error when user starts typing
    if (validationErrors[fieldKey]) {
      setValidationErrors(prev => {
        const newErrors = { ...prev };
        delete newErrors[fieldKey];
        return newErrors;
      });
    }
  };

  const handleSaveTab = async (tabId: string) => {
    if (!schema?.tabs[tabId] || !schema?.fields) return;

    setSavingTab(tabId);
    try {
      // Get only fields for this tab in the new structure
      const tabFields: string[] = [];
      const tabData: Record<string, any> = {};

      // Find fields that belong to this tab
      Object.entries(schema.fields).forEach(([fieldKey, fieldConfig]) => {
        if (fieldConfig.tab === tabId) {
          tabFields.push(fieldKey);
          if (Object.prototype.hasOwnProperty.call(values, fieldKey)) {
            tabData[fieldKey] = values[fieldKey];
          }
        }
      });

      // Validate only this tab's fields
      const errors: Record<string, string> = {};
      let isValid = true;

      tabFields.forEach(fieldKey => {
        const field = schema.fields[fieldKey];
        // Validate if field has validation rules OR if it's a dimension/color type (auto-validation)
        if (field && (field.validation || field.type === 'dimension' || field.type === 'color')) {
          const value = values[fieldKey];
          const error = validateFieldValue(value, field.validation, field.title, field.type, field.attributes);
          if (error) {
            errors[fieldKey] = error;
            isValid = false;
          }
        }
      });

      if (!isValid) {
        setValidationErrors(prev => ({ ...prev, ...errors }));
        toast({
          title: __('Validation errors found', 'supercharger'),
          description: __('Please fix the highlighted fields before saving.', 'supercharger'),
          variant: 'destructive',
        });
        return;
      }

      // Normalize payload to expected types before save
      const map = Object.fromEntries(
        tabFields.map(fieldKey => [
          fieldKey,
          fieldMap
            ? (fieldMap as any)[fieldKey]
            : {
                type: schema.fields[fieldKey].type,
                default: schema.fields[fieldKey].default,
                validation: schema.fields[fieldKey].validation,
                conditional_logic: schema.fields[fieldKey].conditional_logic,
                title: schema.fields[fieldKey].title,
              },
        ])
      );
      const normalizedPayload = normalizeValuesForSave(tabData, map as any);

      const baseUrl = WP_Data.apiUrl || '/wp-json/supercharger/v1/';
      const endpoint = `${baseUrl}${type}s/${slug}/interface`;
      const response = await apiRequest(endpoint, {
        method: 'POST',
        body: JSON.stringify(normalizedPayload),
      });

      if (response.success) {
        // Check if any hash_bind fields were changed
        const hasHashBindChanges = tabFields.some(fieldKey => {
          const field = schema.fields[fieldKey];
          return field?.hash_bind && values[fieldKey] !== originalValues[fieldKey];
        });

        // If hash_bind fields were changed, invalidate stats cache
        if (hasHashBindChanges && type === 'module') {
          dispatch(contentGenerationApi.util.invalidateTags(['Generation']));
          dispatch(indexingApi.util.invalidateTags(['Index']));
        }

        // Update original data only for this tab's fields
        const newOriginalData = { ...originalValues };
        tabFields.forEach(fieldKey => {
          newOriginalData[fieldKey] = values[fieldKey];
        });
        setOriginalValues(newOriginalData);

        // Clear validation errors for this tab
        const newErrors = { ...validationErrors };
        tabFields.forEach(fieldKey => {
          delete newErrors[fieldKey];
        });
        setValidationErrors(newErrors);

        toast({
          title: __('Success', 'supercharger'),
          /* translators: %s: tab/settings label name */
          description: sprintf(__('%s settings saved successfully', 'supercharger'), schema.tabs[tabId].label),
          variant: 'success',
        });
      } else {
        if (response.data?.errors) {
          setValidationErrors(prev => ({ ...prev, ...response.data.errors }));
          toast({
            title: __('Validation errors found', 'supercharger'),
            description: __('Please fix the highlighted fields.', 'supercharger'),
            variant: 'destructive',
          });
        } else {
          throw new Error(response.message || 'Save failed');
        }
      }
    } catch (error) {
      console.error(`Error saving ${type} settings:`, error);
      toast({
        title: __('Error', 'supercharger'),
        /* translators: %1$s: tab/settings label name, %2$s: error message */
        description: sprintf(__('Failed to save %1$s settings: %2$s', 'supercharger'), schema?.tabs[tabId]?.label || __('tab', 'supercharger'), error instanceof Error ? error.message : __('Unknown error occurred', 'supercharger')),
        variant: 'destructive',
      });
    } finally {
      setSavingTab(null);
    }
  };

  const handleClose = () => {
    // Check if there are active processes first
    if (hasActiveProcess()) {
      setShowProcessDialog(true);
      return;
    }

    // Check for unsaved changes
    if (hasChanges) {
      if (window.confirm(__('You have unsaved changes. Are you sure you want to close?', 'supercharger'))) {
        onClose();
      }
    } else {
      onClose();
    }
  };

  const handleForceClose = () => {
    stopAllProcesses();
    setShowProcessDialog(false);
    onClose();
  };

  type ModalFieldWithId = InterfaceData['fields'][string] & { id: string };

  const getFieldsForTab = (tabId: string): ModalFieldWithId[] => {
    if (!schema?.fields) return [];

    // In the new interface structure, fields specify their tab via the 'tab' property
    return Object.entries(schema.fields)
      .filter(([, field]) => field.tab === tabId)
      .map(([fieldId, fieldConfig]) => ({
        ...fieldConfig,
        id: fieldId,
      }))
      .filter(field => shouldShow(field, values));
  };

  const renderContent = () => {
    if (isLoading) {
      return (
        <div className="flex items-center justify-center p-8">
          <Loader2 className="h-8 w-8 animate-spin" />
          <span className="ml-2">{__('Loading settings...', 'supercharger')}</span>
        </div>
      );
    }

    if (!schema) {
      return (
        <div className="text-center p-8">
          <p className="text-muted-foreground">{__('No settings data available', 'supercharger')}</p>
        </div>
      );
    }
    const tabs = schema.tabs || {};
    const HIDDEN_TABS = ['documentation', 'integration'];
    const tabIds = Object.keys(tabs).filter(id => !HIDDEN_TABS.includes(id));

    if (tabIds.length === 0) {
      return (
        <div className="text-center p-8">
          <p className="text-muted-foreground">No settings configured for this {type}</p>
        </div>
      );
    }

    return (
      <div className="space-y-6">
        {/* Settings tabs */}
        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
          <TabsList className="inline-flex h-10 items-center justify-center rounded-md bg-muted p-1 text-muted-foreground">
            {tabIds.map(tabId => {
              const tab = tabs[tabId];
              const tabFields = getFieldsForTab(tabId);
              const hasErrors = tabFields.some(field => validationErrors[field.id]);

              return (
                <TabsTrigger key={tabId} value={tabId} className={cn('relative', hasErrors && 'text-destructive')}>
                  {tab.label}
                  {hasErrors && <div className="absolute -top-1 -right-1 w-2 h-2 bg-destructive rounded-full" />}
                </TabsTrigger>
              );
            })}
          </TabsList>

          <div className="mt-6">
            {tabIds.map(tabId => {
              const tab = tabs[tabId];
              const fields = getFieldsForTab(tabId);
              const hasChanges = Object.keys(tabChanges[tabId] || {}).length > 0;
              const hasInteractiveFields = tab.has_interactive_fields === true;
              const hasPreview = tab.preview && tab.preview.length > 0;

              // Filter out preview fields for tabs with integrated preview
              const displayFields = hasPreview ? fields.filter(f => f.type !== 'preview') : fields;

              return (
                <TabsContent key={tabId} value={tabId} className="mt-0">
                  <div className="flex items-center justify-between mb-4">
                    <div className="flex items-center gap-2">
                      <h3 className="text-lg font-medium">{tab.label}</h3>
                      {hasChanges && (
                        <Badge variant="secondary" className="text-xs">
                          {/* translators: %d: number of unsaved changes in tab */ sprintf(_n('%d change', '%d changes', Object.keys(tabChanges[tabId] || {}).length, 'supercharger'), Object.keys(tabChanges[tabId] || {}).length)}
                        </Badge>
                      )}
                    </div>
                  </div>

                  {/* Split layout for tabs with preview */}
                  {hasPreview ? (
                    <div className="flex flex-col lg:flex-row gap-6 h-[calc(100vh-280px)]">
                      {/* Preview panel - fills remaining space */}
                      <div className="w-full lg:flex-1 h-full order-2 lg:order-1 min-w-0">
                        <DesignPreview
                          modes={tab.preview || []}
                          moduleSlug={slug}
                          values={values}
                          className="h-full"
                          onPreviewModeChange={setActivePreviewMode}
                        />
                      </div>

                      {/* Settings panel - fixed 340px width on desktop, scrollable */}
                      <div className="w-full lg:w-[340px] lg:shrink-0 flex flex-col order-1 lg:order-2 h-full overflow-y-auto pr-3">
                        <div className="space-y-4 flex-1">
                          {displayFields.length === 0 ? (
                            <p className="text-center text-muted-foreground py-8">{__('No visible fields in this tab', 'supercharger')}</p>
                          ) : (
                            <>
                              {groupFieldsByFieldset(displayFields).map(item => {
                                if (isFieldset(item)) {
                                  return (
                                    <FieldsetRenderer
                                      key={item.id}
                                      fieldset={item}
                                      values={values}
                                      onChange={handleFieldChange}
                                      validationErrors={validationErrors}
                                      moduleSlug={slug}
                                    />
                                  );
                                } else {
                                  return (
                                    <FieldRenderer
                                      key={item.id}
                                      fieldKey={item.id}
                                      config={item}
                                      value={values[item.id]}
                                      onChange={(value: any) => handleFieldChange(item.id, value)}
                                      settings={values}
                                      error={validationErrors[item.id]}
                                      moduleSlug={slug}
                                    />
                                  );
                                }
                              })}
                            </>
                          )}
                        </div>

                        {/* Save button for settings panel */}
                        {hasInteractiveFields && (
                          <div className="flex justify-start pt-4 border-t mt-4 sticky bottom-0 bg-background">
                            <Button
                              onClick={() => handleSaveTab(tabId)}
                              disabled={!hasChanges || savingTab === tabId}
                              size="sm"
                              className="bg-brand hover:bg-brand/90"
                            >
                              {savingTab === tabId ? (
                                <>
                                  <Loader2 className="h-4 w-4 animate-spin mr-2" />
                                  {__('Saving...', 'supercharger')}
                                </>
                              ) : (
                                <>
                                  <Save className="h-4 w-4 mr-2" />
                                  {__('Save Changes', 'supercharger')}
                                </>
                              )}
                            </Button>
                          </div>
                        )}
                      </div>
                    </div>
                  ) : (
                    /* Standard layout for tabs without preview */
                    <>
                      <ScrollArea className="pr-4">
                        <div className={cn('space-y-6')}>
                          {tab.description && <p className="text-sm text-muted-foreground">{tab.description}</p>}

                          {displayFields.length === 0 ? (
                            <p className="text-center text-muted-foreground py-8">{__('No visible fields in this tab', 'supercharger')}</p>
                          ) : (
                            <div className={cn('space-y-4', tabId === 'settings' && 'lg:columns-2 lg:gap-5')}>
                              {groupFieldsByFieldset(displayFields).map(item => {
                                if (isFieldset(item)) {
                                  return (
                                    <FieldsetRenderer
                                      key={item.id}
                                      fieldset={item}
                                      values={values}
                                      onChange={handleFieldChange}
                                      validationErrors={validationErrors}
                                      moduleSlug={slug}
                                    />
                                  );
                                } else {
                                  return (
                                    <FieldRenderer
                                      key={item.id}
                                      fieldKey={item.id}
                                      config={item}
                                      value={values[item.id]}
                                      onChange={(value: any) => handleFieldChange(item.id, value)}
                                      settings={values}
                                      error={validationErrors[item.id]}
                                      moduleSlug={slug}
                                    />
                                  );
                                }
                              })}
                            </div>
                          )}
                        </div>
                      </ScrollArea>

                      {/* Individual save button at the bottom of each tab */}
                      {hasInteractiveFields && (
                        <div className="flex justify-start pt-4 border-t mt-4">
                          <Button
                            onClick={() => handleSaveTab(tabId)}
                            disabled={!hasChanges || savingTab === tabId}
                            size="sm"
                            className="bg-brand hover:bg-brand/90"
                          >
                            {savingTab === tabId ? (
                              <>
                                <Loader2 className="h-4 w-4 animate-spin mr-2" />
                                {__('Saving...', 'supercharger')}
                              </>
                            ) : (
                              <>
                                <Save className="h-4 w-4 mr-2" />
                                {__('Save Changes', 'supercharger')}
                              </>
                            )}
                          </Button>
                        </div>
                      )}
                    </>
                  )}
                </TabsContent>
              );
            })}
          </div>
        </Tabs>
      </div>
    );
  };

  return (
    <>
      <Dialog open={isOpen} onOpenChange={handleClose}>
        <DialogContent
          className={cn(
            'w-[95vw] max-h-[calc(100vh-20px)] flex flex-col border-0',
            !isInitialRender && 'transition-[max-width] duration-300 ease-in-out'
          )}
          style={{ maxWidth: modalMaxWidth }}
        >
          <DialogHeader className="flex-shrink-0">
            <DialogTitle className="flex items-center gap-2">
              <Settings className="h-5 w-5" />
              {name}
            </DialogTitle>
          </DialogHeader>

          <div className="flex-1 overflow-auto">{renderContent()}</div>
        </DialogContent>
      </Dialog>

      {/* Process warning dialog */}
      <AlertDialog open={showProcessDialog} onOpenChange={setShowProcessDialog}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{__('Process in Progress', 'supercharger')}</AlertDialogTitle>
            <AlertDialogDescription>
              {__('Indexing or content generation is currently running. If you close this modal, the process will be stopped. Are you sure you want to continue?', 'supercharger')}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{__('Stay in Modal', 'supercharger')}</AlertDialogCancel>
            <AlertDialogAction onClick={handleForceClose} className="bg-destructive hover:bg-destructive/90">
              {__('Stop and Close', 'supercharger')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
