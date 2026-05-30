import { useState, useEffect } from 'react';
import { useSearchParams, useNavigate } from 'react-router-dom';
import { IndexingSection } from '@/components/pages/tools/IndexingSection';
import { ContentGenerationSection } from '@/components/pages/tools/ContentGenerationSection';
import { RecentActivity } from '@/components/pages/tools/RecentActivity';
import { StatusNotice } from '@/components/pages/dashboard/StatusNotice';
import { Button } from '@/components/ui/button';
import { useGetConfigQuery } from '@/store/api/config';
import { __ } from '@wordpress/i18n';

export function Tools() {
  const [searchParams, setSearchParams] = useSearchParams();
  const navigate = useNavigate();
  const { data: config } = useGetConfigQuery();
  const tabFromUrl = searchParams.get('tab');
  const [activeTab, setActiveTab] = useState(tabFromUrl === 'activity' ? 'activity' : 'indexing');

  const handleNavigate = (page: string) => navigate(`/${page}`);

  // Update URL when tab changes
  const handleTabChange = (tab: string) => {
    setActiveTab(tab);
    if (tab === 'activity') {
      setSearchParams({ tab: 'activity' });
    } else {
      setSearchParams({});
    }
  };

  // Sync tab from URL on mount
  useEffect(() => {
    if (tabFromUrl === 'activity') {
      setActiveTab('activity');
    }
  }, [tabFromUrl]);

  return (
    <div className="page-container">
      <StatusNotice providerStatus={config?.providerStatus} providerName={config?.providerName} embeddingStatus={config?.embeddingStatus} onNavigate={handleNavigate} />
      <div className="mb-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('Tools', 'supercharger')}</h1>
        <p className="text-gray-600">{__('Utilities and maintenance tools for your AI features', 'supercharger')}</p>
      </div>

      <div className="flex flex-wrap gap-2 mb-6">
        <Button
          variant={activeTab === 'indexing' ? 'default' : 'outline'}
          size="sm"
          onClick={() => handleTabChange('indexing')}
          className={activeTab === 'indexing' ? 'bg-brand hover:bg-brand/90' : ''}
        >
          {__('Content & Indexing', 'supercharger')}
        </Button>
        <Button
          variant={activeTab === 'activity' ? 'default' : 'outline'}
          size="sm"
          onClick={() => handleTabChange('activity')}
          className={activeTab === 'activity' ? 'bg-brand hover:bg-brand/90' : ''}
        >
          {__('Recent Activity', 'supercharger')}
        </Button>
      </div>

      {activeTab === 'indexing' && (
        <div className="space-y-8">
          <IndexingSection />
          <ContentGenerationSection />
        </div>
      )}

      {activeTab === 'activity' && <RecentActivity />}
    </div>
  );
}
