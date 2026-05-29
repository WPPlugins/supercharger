// Grid of modules
import { ModuleItem, ModuleCard } from './ModuleCard';
import { __ } from '@wordpress/i18n';

interface ModulesGridProps {
  modules: ModuleItem[];
  onToggle: (id: string) => void;
  onSettings?: (id: string, title: string) => void;
}

export function ModulesGrid({ modules, onToggle, onSettings }: ModulesGridProps) {
  if (modules.length === 0) {
    return (
      <div className="text-center py-12">
        <p className="text-gray-500">{__('No modules found in this category.', 'supercharger')}</p>
      </div>
    );
  }
  return (
    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
      {modules.map(m => (
        <ModuleCard key={m.id} module={m} onToggle={onToggle} onSettings={onSettings} />
      ))}
    </div>
  );
}
