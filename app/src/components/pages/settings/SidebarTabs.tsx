// Sidebar with dynamic tab buttons
import { SettingsTab, FixedTab } from '@/types/settings';
import { __ } from '@wordpress/i18n';

interface TabInfo {
  id: string;
  title: string;
  description?: string;
}

interface SidebarTabsProps {
  activeTab: SettingsTab;
  onChange: (tab: SettingsTab) => void;
  dynamicTabs: TabInfo[];
}

const FIXED_TAB_INFO: Record<FixedTab, { title: () => string }> = {
  privacy: { title: () => __('Privacy', 'supercharger') },
  'import-export': { title: () => __('Import/Export', 'supercharger') },
};

export function SidebarTabs({ activeTab, onChange, dynamicTabs }: SidebarTabsProps) {
  // Combine dynamic tabs with fixed tabs
  const allTabs = [
    ...dynamicTabs,
    ...Object.entries(FIXED_TAB_INFO).map(([id, info]) => ({
      id,
      title: info.title(),
    })),
  ];

  return (
    <div className="w-full md:w-64 md:flex-shrink-0">
      <nav className="grid grid-cols-2 gap-2 md:block md:gap-0 md:space-y-1">
        {allTabs.map(tab => (
          <button
            key={tab.id}
            onClick={() => onChange(tab.id)}
            className={`w-full text-left px-3 py-2 rounded-lg text-sm font-medium transition-colors ${
              activeTab === tab.id
                ? 'bg-brand-50 text-brand-700 border border-brand-200'
                : 'text-gray-700 hover:bg-gray-50'
            }`}
          >
            {tab.title}
          </button>
        ))}
      </nav>
    </div>
  );
}
