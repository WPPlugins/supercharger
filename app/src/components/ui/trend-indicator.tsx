/**
 * TrendIndicator component for displaying stat changes.
 *
 * Shows direction arrows and change labels with appropriate coloring based on severity.
 * - severity: 'significant' = colored (green for up, red for down)
 * - severity: 'soft' = neutral gray color with arrow
 * - severity: 'none' or neutral direction = gray text, no arrow
 */

import { ArrowTrendingUpIcon, ArrowTrendingDownIcon, MinusIcon } from '@heroicons/react/24/outline';
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { StatChange } from '@/store/api/stats';

interface TrendIndicatorProps {
  change: StatChange;
  className?: string;
}

export function TrendIndicator({ change, className }: TrendIndicatorProps) {
  const { direction, severity = 'significant', label, tooltip } = change;

  // No change at all - show simple text.
  if (direction === 'neutral' && change.value === 0) {
    return (
      <Tooltip>
        <TooltipTrigger asChild>
          <p className={cn('text-xs text-gray-400 cursor-help', className)}>
            {label === '0%' ? 'No change' : label}
          </p>
        </TooltipTrigger>
        <TooltipContent>{tooltip || 'No data recorded for this metric in either period.'}</TooltipContent>
      </Tooltip>
    );
  }

  // Determine color based on severity and direction.
  // - Positive changes (up) are always green
  // - Negative changes: 'significant' = red, 'soft'/'none' = gray
  let colorClass = 'text-gray-500';

  if (direction === 'up') {
    // Positive changes are always green.
    colorClass = 'text-green-600';
  } else if (direction === 'down' && severity === 'significant') {
    // Only significant negative changes are red.
    colorClass = 'text-red-500';
  }

  // Select appropriate icon.
  let TrendIcon = MinusIcon;
  if (direction === 'up') {
    TrendIcon = ArrowTrendingUpIcon;
  } else if (direction === 'down') {
    TrendIcon = ArrowTrendingDownIcon;
  }

  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <div className={cn('flex items-center gap-1 cursor-help', colorClass, className)}>
          <TrendIcon className="w-3.5 h-3.5" />
          <span className="text-xs font-medium">{label}</span>
        </div>
      </TooltipTrigger>
      <TooltipContent>{tooltip || `${label} vs previous period`}</TooltipContent>
    </Tooltip>
  );
}
