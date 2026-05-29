// Single module card with enable toggle and actions
import { Card } from '@/components/ui/card';
import { LoadingSwitch } from '@/components/ui/loading-switch';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip';
import { Cog6ToothIcon, SparklesIcon, LockClosedIcon } from '@heroicons/react/24/outline';
import { __ } from '@wordpress/i18n';
import { useUpgradeAction } from '@/lib/upgrade';

// Badge styling configurations
const BADGE_STYLES = {
  new: 'bg-[#D7FFEA] text-[#008831] border-0',
  hot: 'bg-[#FFE8EA] text-[#FF0000] border-0',
  beta: 'bg-brand-50 text-brand border-0',
  experimental: 'bg-purple-50 text-purple-600 border-0',
  updated: 'bg-amber-50 text-amber-600 border-0',
} as const;

function getBadgeStyle(badge: string): string {
  return BADGE_STYLES[badge as keyof typeof BADGE_STYLES] || BADGE_STYLES.new;
}

export interface ModuleItem {
  id: string;
  title: string;
  description: string;
  iconUrl?: string; // optional data URI string (e.g. data:image/svg+xml;base64,...)
  iconSvg?: string; // optional raw inline SVG markup (preferred for CSS coloring)
  category: string;
  requiredLicense: 'free' | 'pro' | 'enterprise';
  badge?: 'new' | 'hot' | 'beta' | 'experimental' | 'updated'; // module badge type
  isEnabled: boolean;
  hasSettings: boolean;
  locked?: boolean; // computed from current license vs required
  isLoading?: boolean; // loading state for toggle action
}

interface ModuleCardProps {
  module: ModuleItem;
  onToggle: (id: string) => void;
  onSettings?: (id: string, title: string) => void;
}

export function ModuleCard({ module, onToggle, onSettings }: ModuleCardProps) {
  const handleUpgrade = useUpgradeAction();
  return (
    <Card className="rounded-md group hover:shadow-md transition-shadow relative overflow-visible py-0 pt-3 pb-1 pl-2 pr-2 h-full flex flex-col">
      {(module.requiredLicense !== 'free' || module.badge) && (
        <div className="absolute -top-2 -right-2 flex gap-1 z-10">
          {module.badge && (
            <Badge
              className={`text-[11px] leading-none px-2 py-[4px] font-bold rounded-[4px] -tracking-[0.08em] ${getBadgeStyle(
                module.badge
              )}`}
            >
              {module.badge.charAt(0).toUpperCase() + module.badge.slice(1)}
            </Badge>
          )}

          {module.requiredLicense !== 'free' && (
            <Badge className="text-[11px] leading-none px-2 py-[4px] font-bold rounded-[4px] -tracking-[0.08em] bg-brand-50 text-brand-600 border-0">
              {module.requiredLicense.charAt(0).toUpperCase() + module.requiredLicense.slice(1)}
            </Badge>
          )}
        </div>
      )}
      <div className="p-2 flex flex-col h-full">
        <div className="flex items-start gap-3 mb-2 flex-1">
          <div
            className="w-[50px] h-[50px] rounded-[11px] flex-shrink-0 p-[1px]"
            style={{
              background: module.isEnabled ? 'linear-gradient(82.69deg, #6C79FF 2.96%, #EFA2FF 100.26%)' : '#E5E7EB',
            }}
          >
            <div
              className="w-full h-full rounded-[10px] flex items-center justify-center"
              style={{
                background: module.isEnabled ? 'linear-gradient(100deg, #F2F2FF 25.1%, #FFF1FF 94.48%)' : '#F3F4F6',
              }}
            >
              {module.iconSvg ? (
                <span
                  className={`inline-block w-7 h-7 [&>svg]:w-7 [&>svg]:h-7 ${
                    module.isEnabled ? 'text-brand' : 'text-gray-400'
                  }`}
                  aria-hidden
                  dangerouslySetInnerHTML={{ __html: module.iconSvg }}
                />
              ) : module.iconUrl ? (
                <img src={module.iconUrl} alt="" className="w-7 h-7" aria-hidden />
              ) : (
                <SparklesIcon className={`w-7 h-7 ${module.isEnabled ? 'text-brand' : 'text-gray-400'}`} />
              )}
            </div>
          </div>
          <div className="flex-1 min-w-0 pr-8">
            <h3 className="font-semibold text-gray-900 mb-1 text-sm leading-tight">{module.title}</h3>
            <p className="text-xs text-gray-600 leading-relaxed">{module.description}</p>
          </div>
        </div>
        <div className="flex items-center justify-between border-t border-gray-100 pt-1 mt-auto">
          <LoadingSwitch
            checked={module.isEnabled && !module.locked}
            onCheckedChange={() => onToggle(module.id)}
            disabled={module.locked}
            loading={module.isLoading}
          />
          {module.locked ? (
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
                  className="p-1 h-7 w-7 flex items-center justify-center text-gray-400 hover:text-gray-600 transition-colors cursor-pointer"
                  aria-label={__('PRO feature — click to upgrade', 'supercharger')}
                >
                  <LockClosedIcon className="w-4 h-4" />
                </span>
              </TooltipTrigger>
              <TooltipContent>{__('PRO feature — click to upgrade', 'supercharger')}</TooltipContent>
            </Tooltip>
          ) : (
            module.isEnabled &&
            module.hasSettings &&
            onSettings && (
              <Button
                variant="ghost"
                size="sm"
                title={__('Settings', 'supercharger')}
                onClick={() => onSettings(module.id, module.title)}
                className="opacity-0 group-hover:opacity-100 transition-opacity p-1 h-7 w-7"
              >
                <Cog6ToothIcon className="w-4 h-4 text-gray-600" />
              </Button>
            )
          )}
        </div>
      </div>
    </Card>
  );
}
