import { useNavigate } from 'react-router-dom';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Progress } from '@/components/ui/progress';
import { useGetAIStatsQuery } from '@/store/api/aiStats';
import { Skeleton } from '@/components/ui/skeleton';
import { AlertCircle, DollarSign, Activity, Calculator } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { __, _n, sprintf } from '@wordpress/i18n';

interface AIStatsCardProps {
  className?: string;
}

export function AIStatsCard({ className }: AIStatsCardProps) {
  const navigate = useNavigate();
  const { data: stats, isLoading, isError } = useGetAIStatsQuery();

  const formatCurrency = (amount: number): string => {
    return amount % 1 === 0 ? amount.toString() : amount.toString().replace(/\.?0+$/, '');
  };

  if (isLoading) {
    return (
      <Card className={className}>
        <CardHeader className="pb-3">
          <CardTitle className="text-base font-medium flex items-center gap-2">
            <Calculator className="w-5 h-5 text-brand-600" />
            {__('AI Usage & Costs', 'supercharger')}
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <Skeleton className="h-4 w-full" />
          <Skeleton className="h-6 w-24" />
          <div className="grid grid-cols-2 gap-4">
            <Skeleton className="h-12 w-full" />
            <Skeleton className="h-12 w-full" />
          </div>
        </CardContent>
      </Card>
    );
  }

  if (isError || !stats) {
    return (
      <Card className={className}>
        <CardHeader className="pb-3">
          <CardTitle className="text-base font-medium flex items-center gap-2">
            <Calculator className="w-5 h-5 text-brand-600" />
            {__('AI Usage & Costs', 'supercharger')}
          </CardTitle>
        </CardHeader>
        <CardContent>
          <div className="flex items-center gap-2 text-red-600">
            <AlertCircle className="w-4 h-4" />
            <span className="text-sm">{__('Failed to load AI statistics', 'supercharger')}</span>
          </div>
        </CardContent>
      </Card>
    );
  }

  const getStatusColor = (status: string) => {
    switch (status) {
      case 'critical':
        return 'bg-red-100 text-red-700 border-red-200';
      case 'warning':
        return 'bg-amber-100 text-amber-700 border-amber-200';
      case 'moderate':
        return 'bg-brand-100 text-brand-700 border-brand-200';
      default:
        return 'bg-green-100 text-green-700 border-green-200';
    }
  };

  const getStatusLabel = (status: string) => {
    switch (status) {
      case 'critical':
        return __('Critical', 'supercharger');
      case 'warning':
        return __('Warning', 'supercharger');
      case 'moderate':
        return __('Moderate', 'supercharger');
      default:
        return __('Healthy', 'supercharger');
    }
  };

  const buildRequestsTooltip = (): string => {
    if (stats.totalRequests === 0) {
      return __('No API requests today', 'supercharger');
    }
    const parts: string[] = [];
    /* translators: %d: number of API requests */
    parts.push(sprintf(_n('%d API request', '%d API requests', stats.totalRequests, 'supercharger'), stats.totalRequests));
    if (stats.embeddingRequests > 0) {
      /* translators: %d: number of embedding requests */
      parts.push(sprintf(_n('%d embedding', '%d embeddings', stats.embeddingRequests, 'supercharger'), stats.embeddingRequests));
    }
    if (stats.chatRequests > 0) {
      /* translators: %d: number of chat requests */
      parts.push(sprintf(_n('%d chat', '%d chats', stats.chatRequests, 'supercharger'), stats.chatRequests));
    }
    return parts.join(', ');
  };

  return (
    <Card className={className}>
      <CardHeader className="pb-3">
        <div className="flex items-center justify-between">
          <CardTitle className="text-base font-medium flex items-center gap-2">
            <Calculator className="w-5 h-5 text-brand-600" />
            {__('AI Usage & Costs', 'supercharger')}
          </CardTitle>
          <div className="flex items-center gap-2">
            {stats.isDryRunMode && (
              <Badge variant="outline" className="text-xs">
                {__('Dry Run', 'supercharger')}
              </Badge>
            )}
            <Badge className={`text-xs ${getStatusColor(stats.status)}`}>{getStatusLabel(stats.status)}</Badge>
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-4">
        {/* Cost Usage */}
        <div>
          <div className="flex items-center justify-between mb-2">
            <div className="flex items-center gap-2">
              <DollarSign className="w-4 h-4 text-green-600" />
              <span className="text-sm font-medium">
                {__("Today's Cost", 'supercharger')}{' '}
                {stats.isDryRunMode && <span className="text-xs text-gray-500">({__('simulated', 'supercharger')})</span>}
              </span>
            </div>

            <TooltipProvider>
              <Tooltip>
                <TooltipTrigger asChild>
                  <span className="text-sm text-gray-600">
                    ${formatCurrency(stats.todaysCost)} / ${formatCurrency(stats.dailyLimit)}
                  </span>
                </TooltipTrigger>
                <TooltipContent>
                  <p>{/* translators: %s: usage percentage value (e.g. 42.5) */ sprintf(__('%s%% of daily limit used', 'supercharger'), stats.usagePercentage.toFixed(1))}</p>
                </TooltipContent>
              </Tooltip>
            </TooltipProvider>
          </div>
          <Progress value={Math.min(stats.usagePercentage, 100)} className="h-2" />
        </div>

        {/* Quick Stats Grid */}
        <div className="space-y-2">
          <div className="text-left">
            <TooltipProvider>
              <Tooltip>
                <TooltipTrigger asChild>
                  <div className="flex items-center gap-1 cursor-help">
                    <Activity className="w-4 h-4 text-purple-600" />
                    <span className="text-lg font-semibold ml-2">
                      {stats.totalTokens > 1000 ? `${(stats.totalTokens / 1000).toFixed(1)}K` : stats.totalTokens}
                    </span>
                    <span className="text-xs text-gray-600 ml-1">{__('Tokens processed today', 'supercharger')}</span>
                  </div>
                </TooltipTrigger>
                <TooltipContent>
                  <p>{buildRequestsTooltip()}</p>
                </TooltipContent>
              </Tooltip>
            </TooltipProvider>
          </div>
        </div>

        {/* Configuration Status */}
        {!stats.isConfigured && (
          <div
            onClick={() => navigate('/settings')}
            className="flex items-center gap-2 text-amber-600 bg-amber-50 p-2 rounded-md hover:bg-amber-100 transition-colors cursor-pointer"
          >
            <AlertCircle className="w-4 h-4" />
            <span className="text-xs">{__('AI provider not configured', 'supercharger')}</span>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
