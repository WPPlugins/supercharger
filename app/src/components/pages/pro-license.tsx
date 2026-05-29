import { useState } from 'react';
import { LicenseStatusCard } from '@/components/pages/pro-license/LicenseStatusCard';
import { ProSidebarCard } from '@/components/pages/dashboard/ProSidebarCard';
import { NewsletterCard } from '@/components/pages/pro-license/NewsletterCard';
import {
  useGetLicenseStatusQuery,
  useActivateLicenseMutation,
  useDeactivateLicenseMutation,
} from '@/store/api/license';
import type { LicenseSource } from '@/lib/license';
import { Loader2 } from 'lucide-react';
import { __ } from '@wordpress/i18n';

export function ProLicense() {
  const [licenseKey, setLicenseKey] = useState('');
  const [licenseType, setLicenseType] = useState<LicenseSource>('envato');
  const [error, setError] = useState<string | null>(null);

  // RTK Query hooks
  const { data: license, isLoading: isLoadingStatus } = useGetLicenseStatusQuery();
  const [activateLicense, { isLoading: isActivating }] = useActivateLicenseMutation();
  const [deactivateLicense, { isLoading: isDeactivating }] = useDeactivateLicenseMutation();

  const handleActivate = async () => {
    setError(null);

    try {
      const result = await activateLicense({
        license_key: licenseKey,
        license_type: licenseType,
      }).unwrap();

      // Clear input on success
      setLicenseKey('');

      // Show success message (could use toast)
      console.log('License activated:', result.message);
    } catch (err) {
      // Handle error
      const errorMessage =
        (err as { data?: { message?: string } })?.data?.message || __('Failed to activate license. Please try again.', 'supercharger');
      setError(errorMessage);
    }
  };

  const handleDeactivate = async () => {
    setError(null);

    try {
      await deactivateLicense().unwrap();
      console.log('License deactivated');
    } catch (err) {
      const errorMessage =
        (err as { data?: { message?: string } })?.data?.message || __('Failed to deactivate license. Please try again.', 'supercharger');
      setError(errorMessage);
    }
  };

  if (isLoadingStatus) {
    return (
      <div className="page-container">
        <div className="flex items-center justify-center min-h-[400px]">
          <Loader2 className="w-8 h-8 animate-spin text-gray-400" />
        </div>
      </div>
    );
  }

  const isActive = license?.is_active ?? false;

  return (
    <div className="page-container">
      <div className="mb-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">{__('PRO & License', 'supercharger')}</h1>
        <p className="text-gray-600">{__('Manage your Supercharger PRO license', 'supercharger')}</p>
      </div>
      <div className="grid grid-cols-1 lg:grid-cols-5 gap-8">
        <div className="lg:col-span-3 space-y-6">
          <LicenseStatusCard
            license={license ?? null}
            licenseKey={licenseKey}
            licenseType={licenseType}
            isActivating={isActivating}
            isDeactivating={isDeactivating}
            error={error}
            setLicenseKey={setLicenseKey}
            setLicenseType={setLicenseType}
            onActivate={handleActivate}
            onDeactivate={handleDeactivate}
          />
          <NewsletterCard isProActive={isActive} />
        </div>
        <div className="lg:col-span-2">
          <ProSidebarCard license={license?.tier ?? 'free'} />
        </div>
      </div>
    </div>
  );
}
