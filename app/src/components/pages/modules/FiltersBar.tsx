// Category filters and bulk actions bar
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { __ } from '@wordpress/i18n';

interface FiltersBarProps {
  categories: string[];
  selected: string;
  onSelect: (c: string) => void;
  onEnableAll: () => void;
  onDisableAll: () => void;
  isEnablingAll?: boolean;
  isDisablingAll?: boolean;
  canEnableAll?: boolean;
  canDisableAll?: boolean;
  enableAllTooltip?: string;
  disableAllTooltip?: string;
}

export function FiltersBar({
  categories,
  selected,
  onSelect,
  onEnableAll,
  onDisableAll,
  isEnablingAll = false,
  isDisablingAll = false,
  canEnableAll = true,
  canDisableAll = true,
  enableAllTooltip = __('Enable all modules', 'supercharger'),
  disableAllTooltip = __('Disable all modules', 'supercharger'),
}: FiltersBarProps) {
  return (
    <div className="mb-6 flex flex-col sm:flex-row gap-4 justify-between">
      <div className="flex flex-wrap gap-2">
        {categories.map(category => (
          <Button
            key={category}
            variant={selected === category ? 'default' : 'outline'}
            size="sm"
            onClick={() => onSelect(category)}
            className={selected === category ? 'bg-brand hover:bg-brand/90' : ''}
          >
            {category}
          </Button>
        ))}
      </div>
      <div className="flex gap-2">
        <Tooltip>
          <TooltipTrigger asChild>
            <Button
              variant="outline"
              size="sm"
              onClick={onEnableAll}
              disabled={!canEnableAll || isEnablingAll || isDisablingAll}
              className="min-w-[80px]"
            >
              {isEnablingAll && <Spinner size="sm" className="mr-2" />}
              {__('Enable All', 'supercharger')}
            </Button>
          </TooltipTrigger>
          <TooltipContent>
            <p>{enableAllTooltip}</p>
          </TooltipContent>
        </Tooltip>

        <Tooltip>
          <TooltipTrigger asChild>
            <Button
              variant="outline"
              size="sm"
              onClick={onDisableAll}
              disabled={!canDisableAll || isEnablingAll || isDisablingAll}
              className="min-w-[84px]"
            >
              {isDisablingAll && <Spinner size="sm" className="mr-2" />}
              {__('Disable All', 'supercharger')}
            </Button>
          </TooltipTrigger>
          <TooltipContent>
            <p>{disableAllTooltip}</p>
          </TooltipContent>
        </Tooltip>
      </div>
    </div>
  );
}
