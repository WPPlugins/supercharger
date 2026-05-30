// Page orchestrator composed of smaller components
import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useNavigate } from 'react-router-dom';
import { WelcomeHeader } from '@/components/pages/dashboard/WelcomeHeader';
import { GridBackground } from '@/components/pages/dashboard/GridBackground';
import { StatCards } from '@/components/pages/dashboard/StatCards';
import { ContentIndexingCard } from '@/components/pages/dashboard/ContentIndexingCard';
import { ContentGenerationCard } from '@/components/pages/dashboard/ContentGenerationCard';
import { ActiveModulesCard } from '@/components/pages/dashboard/ActiveModulesCard';
import { CronStatusCards } from '@/components/pages/dashboard/CronStatusCards';
import { PerformanceMetrics } from '@/components/pages/dashboard/PerformanceMetrics';
import { InsightsBanner } from '@/components/pages/dashboard/InsightsBanner';
import { Sidebar } from '@/components/pages/dashboard/Sidebar';
import { useGetConfigQuery } from '@/store/api/config';
import { useGetOverallStatsQuery, type Period } from '@/store/api/stats';
import { Skeleton } from '@/components/ui/skeleton';

export function Dashboard() {
  const navigate = useNavigate();
  const [period, setPeriod] = useState<Period>('7d');
  const { data: config, isLoading: configLoading, isError: configError } = useGetConfigQuery();
  const { data: overallData, isLoading: overallLoading } = useGetOverallStatsQuery(period);

  const handleNavigate = (page: string) => navigate(`/${page}`);

  const defaultInsights = {
    sentiment: 'empty' as const,
    headline: '',
    advice: '',
  };

  if (configLoading) {
    return (
      <div className="page-container relative">
        <GridBackground />
        <div className="relative">
          <div className="mb-8">
            <Skeleton className="h-5 w-32 mb-2" />
            <Skeleton className="h-9 w-48 mb-2" />
            <Skeleton className="h-6 w-96" />
          </div>
          <div className="space-y-4">
            <Skeleton className="h-32 w-full" />
            <Skeleton className="h-32 w-full" />
          </div>
        </div>
      </div>
    );
  }

  if (configError) {
    return (
      <div className="page-container relative">
        <GridBackground />
        <div className="relative">
          <div className="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded">
            {__('Failed to load configuration data.', 'supercharger')}
          </div>
        </div>
      </div>
    );
  }

  if (!config) {
    return null;
  }

  return (
    <div className="page-container relative">
      <GridBackground />
      <div className="relative">
        <WelcomeHeader onNavigate={handleNavigate} />
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <div className="lg:col-span-2 space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <StatCards status={config.providerStatus} providerName={config.providerName} />
              <ActiveModulesCard />
              <ContentIndexingCard />
              <ContentGenerationCard />
              <CronStatusCards />
            </div>
            <InsightsBanner
              insights={overallData?.insights || defaultInsights}
              period={period}
              hasAnyData={overallData?.has_any_data ?? false}
              isLoading={overallLoading}
            />
            <PerformanceMetrics period={period} onPeriodChange={setPeriod} />
          </div>
          <Sidebar license={config.license} />
        </div>
      </div>
    </div>
  );
}
