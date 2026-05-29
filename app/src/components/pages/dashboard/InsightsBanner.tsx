/**
 * Smart Insights Banner for Dashboard.
 *
 * Minimalist white card with colored accents for icon and period label.
 * Renders insights data from the API.
 */

import { Card } from '@/components/ui/card';
import { SparklesIcon, ArrowTrendingUpIcon, ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { cn } from '@/lib/utils';
import type { Insights, InsightSentiment, Period } from '@/store/api/stats';
import { __ } from '@wordpress/i18n';

interface InsightsBannerProps {
  insights: Insights;
  period: Period;
  hasAnyData: boolean;
  isLoading?: boolean;
}

const sentimentColors: Record<Exclude<InsightSentiment, 'empty'>, { iconBg: string; icon: string; label: string }> = {
  positive: {
    iconBg: 'bg-green-100',
    icon: 'text-green-600',
    label: 'text-green-600',
  },
  attention: {
    iconBg: 'bg-amber-100',
    icon: 'text-amber-600',
    label: 'text-amber-600',
  },
  neutral: {
    iconBg: 'bg-brand-50',
    icon: 'text-brand-600',
    label: 'text-brand-600',
  },
};

function getSentimentIcon(sentiment: Exclude<InsightSentiment, 'empty'>) {
  switch (sentiment) {
    case 'positive':
      return ArrowTrendingUpIcon;
    case 'attention':
      return ExclamationTriangleIcon;
    case 'neutral':
      return SparklesIcon;
  }
}

function getPeriodTitle(period: Period): string {
  switch (period) {
    case 'today':
      return __("Today's Summary", 'supercharger');
    case '7d':
      return __('Weekly Summary', 'supercharger');
    case '30d':
      return __('Monthly Summary', 'supercharger');
    case 'all':
      return __('All-Time Summary', 'supercharger');
  }
}

function InsightsBannerSkeleton() {
  return (
    <Card className="p-6 rounded-lg border border-gray-100">
      <div className="animate-pulse">
        <div className="flex items-start gap-4">
          <div className="w-12 h-12 bg-gray-200 rounded-full shrink-0" />
          <div className="flex-1 space-y-2">
            <div className="h-3 bg-gray-200 rounded w-28" />
            <div className="h-5 bg-gray-200 rounded w-full" />
            <div className="h-4 bg-gray-200 rounded w-3/4" />
          </div>
        </div>
      </div>
    </Card>
  );
}

export function InsightsBanner({ insights, period, hasAnyData, isLoading }: InsightsBannerProps) {
  if (isLoading) {
    return <InsightsBannerSkeleton />;
  }

  // Don't render if no data exists at all (regardless of selected period).
  if (!hasAnyData) {
    return null;
  }

  // Safely handle sentiment (empty shouldn't happen, but TypeScript needs this).
  const sentiment = insights.sentiment === 'empty' ? 'neutral' : insights.sentiment;
  const colors = sentimentColors[sentiment];
  const SentimentIcon = getSentimentIcon(sentiment);

  return (
    <Card className="p-6 rounded-lg border border-gray-100">
      <div className="flex items-start gap-4">
        <div className={cn('w-12 h-12 rounded-full flex items-center justify-center shrink-0', colors.iconBg)}>
          <SentimentIcon className={cn('w-6 h-6', colors.icon)} />
        </div>
        <div className="flex-1 min-w-0">
          <div className={cn('text-xs font-semibold uppercase tracking-wide mb-1', colors.label)}>
            {getPeriodTitle(period)}
          </div>
          <h3 className="text-lg font-bold leading-tight text-gray-900">{insights.headline}</h3>
          <p className="text-sm mt-1 leading-relaxed text-gray-600">{insights.advice}</p>
        </div>
      </div>
    </Card>
  );
}
