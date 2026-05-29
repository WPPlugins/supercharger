import { useState, useMemo } from 'react';
import { categoriesMap, categoriesList } from '@/lib/wp-data';
import { FiltersBar } from '@/components/pages/modules/FiltersBar';
import { ModulesGrid } from '@/components/pages/modules/ModulesGrid';
import { InterfaceModal } from '@/components/interface-modal';
import { ModuleItem } from '@/components/pages/modules/ModuleCard';
import { useGetModulesQuery, useEnableModuleMutation, useDisableModuleMutation } from '@/store/api/modules';
import { useGetConfigQuery } from '@/store/api/config';
import { useToast } from '@/components/ui/use-toast';
import { Skeleton } from '@/components/ui/skeleton';
import { isFeatureLocked } from '@/lib/license';
import { __, sprintf, _n } from '@wordpress/i18n';

export function Modules() {
  const [selectedCategory, setSelectedCategory] = useState('All');
  const [settingsModule, setSettingsModule] = useState<{ slug: string; name: string } | null>(null);
  const [loadingModules, setLoadingModules] = useState<Set<string>>(new Set());
  const [isEnablingAll, setIsEnablingAll] = useState(false);
  const [isDisablingAll, setIsDisablingAll] = useState(false);
  const { data: apiModules, isLoading, isError } = useGetModulesQuery();
  const { data: config } = useGetConfigQuery();
  const [enableModule] = useEnableModuleMutation();
  const [disableModule] = useDisableModuleMutation();

  const modules: ModuleItem[] = useMemo(() => {
    if (!apiModules || !config) return [];

    return apiModules.map(m => {
      return {
        id: m.slug,
        title: m.title,
        description: m.description,
        iconUrl: m.icon && m.icon.startsWith('data:image') ? m.icon : undefined,
        iconSvg: m.icon && !m.icon.startsWith('data:image') ? m.icon : undefined,
        category: m.category && categoriesMap[m.category] ? categoriesMap[m.category] : 'All',
        requiredLicense: m.license || 'pro',
        badge: m.badge as 'new' | 'hot' | 'beta' | 'experimental' | 'updated' | undefined,
        isEnabled: !!m.enabled,
        hasSettings: !!m.hasSettings, // Use data from server
        locked: isFeatureLocked(m.license || 'pro', config.license),
        isLoading: loadingModules.has(m.slug),
      };
    });
  }, [apiModules, config, loadingModules]);

  const filteredModules =
    selectedCategory === 'All' ? modules : modules.filter(module => module.category === selectedCategory);

  // Calculate button states and tooltips
  const availableModules = filteredModules.filter(m => !m.locked);
  const enabledAvailableModules = availableModules.filter(m => m.isEnabled);
  const disabledAvailableModules = availableModules.filter(m => !m.isEnabled);

  const canEnableAll = disabledAvailableModules.length > 0;
  const canDisableAll = enabledAvailableModules.length > 0;

  const enableAllTooltip = canEnableAll
    // translators: %d: number of disabled modules
    ? /* translators: %d: number of disabled modules */ sprintf(_n('Enable %d disabled module', 'Enable %d disabled modules', disabledAvailableModules.length, 'supercharger'), disabledAvailableModules.length)
    : availableModules.length === 0
    ? __('No modules available in this category', 'supercharger')
    : __('All available modules are already enabled', 'supercharger');

  const disableAllTooltip = canDisableAll
    // translators: %d: number of enabled modules
    ? /* translators: %d: number of enabled modules */ sprintf(_n('Disable %d enabled module', 'Disable %d enabled modules', enabledAvailableModules.length, 'supercharger'), enabledAvailableModules.length)
    : availableModules.length === 0
    ? __('No modules available in this category', 'supercharger')
    : __('All available modules are already disabled', 'supercharger');

  const { toast } = useToast();
  const toggleModule = async (moduleId: string) => {
    const item = modules.find(m => m.id === moduleId);
    if (!item || item.isLoading) return;

    // Add module to loading set
    setLoadingModules(prev => new Set(prev).add(moduleId));

    try {
      if (item.isEnabled) {
        await disableModule({ slug: moduleId }).unwrap();
        /* translators: %s: module title */
        toast({ title: sprintf(__('%s disabled', 'supercharger'), item.title), description: __('Module has been disabled.', 'supercharger'), variant: 'success' });
      } else {
        await enableModule({ slug: moduleId }).unwrap();
        /* translators: %s: module title */
        toast({ title: sprintf(__('%s enabled', 'supercharger'), item.title), description: __('Module has been enabled.', 'supercharger'), variant: 'success' });
      }
    } catch {
      toast({
        /* translators: %s: module title */
        title: sprintf(item.isEnabled ? __('Failed to disable %s', 'supercharger') : __('Failed to enable %s', 'supercharger'), item.title),
        variant: 'destructive',
      });
    } finally {
      // Remove module from loading set
      setLoadingModules(prev => {
        const newSet = new Set(prev);
        newSet.delete(moduleId);
        return newSet;
      });
    }
  };

  const enableAllModules = async () => {
    if (isEnablingAll || !canEnableAll) return;

    setIsEnablingAll(true);
    let enabled = 0;

    try {
      for (const m of filteredModules) {
        if (!m.isEnabled && !m.locked) {
          try {
            await enableModule({ slug: m.id }).unwrap();
            enabled++;
          } catch {
            /* translators: %s: module title */
            toast({ title: sprintf(__('Failed to enable %s', 'supercharger'), m.title), variant: 'destructive' });
          }
        }
      }
      if (enabled > 0) {
        /* translators: %d: number of modules enabled */
        toast({ title: sprintf(_n('Enabled %d module', 'Enabled %d modules', enabled, 'supercharger'), enabled), variant: 'success' });
      }
    } finally {
      setIsEnablingAll(false);
    }
  };

  const disableAllModules = async () => {
    if (isDisablingAll || !canDisableAll) return;

    setIsDisablingAll(true);
    let disabled = 0;

    try {
      for (const m of filteredModules) {
        if (m.isEnabled && !m.locked) {
          try {
            await disableModule({ slug: m.id }).unwrap();
            disabled++;
          } catch {
            /* translators: %s: module title */
            toast({ title: sprintf(__('Failed to disable %s', 'supercharger'), m.title), variant: 'destructive' });
          }
        }
      }
      if (disabled > 0) {
        /* translators: %d: number of modules disabled */
        toast({ title: sprintf(_n('Disabled %d module', 'Disabled %d modules', disabled, 'supercharger'), disabled), variant: 'success' });
      }
    } finally {
      setIsDisablingAll(false);
    }
  };

  return (
    <div className="page-container">
      <div className="mb-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('Modules', 'supercharger')}</h1>
        <p className="text-gray-600">{__('Manage your AI-powered website features', 'supercharger')}</p>
      </div>
      {isError && (
        <div className="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded">{__('Failed to load modules.', 'supercharger')}</div>
      )}
      <FiltersBar
        categories={categoriesList}
        selected={selectedCategory}
        onSelect={setSelectedCategory}
        onEnableAll={enableAllModules}
        onDisableAll={disableAllModules}
        isEnablingAll={isEnablingAll}
        isDisablingAll={isDisablingAll}
        canEnableAll={canEnableAll}
        canDisableAll={canDisableAll}
        enableAllTooltip={enableAllTooltip}
        disableAllTooltip={disableAllTooltip}
      />
      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {[...Array(6)].map((_, i) => (
            <Skeleton key={i} className="h-48 w-full" />
          ))}
        </div>
      ) : (
        <ModulesGrid
          modules={filteredModules}
          onToggle={toggleModule}
          onSettings={(slug, name) => setSettingsModule({ slug, name })}
        />
      )}

      <InterfaceModal
        isOpen={!!settingsModule}
        onClose={() => setSettingsModule(null)}
        type="module"
        slug={settingsModule?.slug || ''}
        name={settingsModule?.name || ''}
      />
    </div>
  );
}
