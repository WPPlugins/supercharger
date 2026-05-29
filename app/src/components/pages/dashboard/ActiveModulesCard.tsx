import { Card } from '@/components/ui/card';
import { Square3Stack3DIcon } from '@heroicons/react/24/outline';
import { useGetModulesQuery } from '@/store/api/modules';
import { useGetConfigQuery } from '@/store/api/config';
import { hasLicenseAccess } from '@/lib/license';
import { Skeleton } from '@/components/ui/skeleton';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

export function ActiveModulesCard() {
  const navigate = useNavigate();
  const { data: modules, isLoading: modulesLoading } = useGetModulesQuery();
  const { data: appConfig, isLoading: configLoading } = useGetConfigQuery();

  const isLoading = modulesLoading || configLoading;

  if (isLoading) {
    return (
      <Card className="p-4 rounded-lg border border-gray-100">
        <Skeleton className="h-10 w-full" />
      </Card>
    );
  }

  const currentTier = appConfig?.license || 'free';
  const totalModules = modules?.filter(m => hasLicenseAccess(m.license, currentTier)).length || 0;
  const activeModules =
    modules?.filter(m => m.enabled && m.status === 'active' && hasLicenseAccess(m.license, currentTier)).length || 0;

  return (
    <Card
      className="p-4 rounded-lg border border-gray-100 cursor-pointer transition-transform duration-200 hover:scale-[1.01]"
      onClick={() => navigate('/modules')}
    >
      <div className="flex items-start gap-3">
        <div
          className={`p-2 rounded-lg  ${
            activeModules === totalModules ? 'bg-brand-50 text-brand-600' : 'bg-gray-100 text-gray-800'
          }`}
        >
          <Square3Stack3DIcon className="w-5 h-5 text-inherit" />
        </div>
        <div className="flex-1">
          <p className="text-sm text-gray-600 mb-1">{__('Active Modules', 'supercharger')}</p>
          <p className="font-semibold text-gray-900">
            {activeModules} / {totalModules}
          </p>
        </div>
      </div>
    </Card>
  );
}
