// License status card with activation / info
import { Card } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { StarIcon, GlobeAltIcon, KeyIcon, ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import type { LicenseStatus, LicenseSource, DeactivationInfo } from '@/lib/license';
import { formatSupportDate, isSupportExpired } from '@/lib/license';
import { __ } from '@wordpress/i18n';

interface LicenseStatusCardProps {
  license: LicenseStatus | null;
  licenseKey: string;
  licenseType: LicenseSource;
  isActivating: boolean;
  isDeactivating: boolean;
  error: string | null;
  setLicenseType: (t: LicenseSource) => void;
  setLicenseKey: (k: string) => void;
  onActivate: () => void;
  onDeactivate: () => void;
}

export function LicenseStatusCard({
  license,
  licenseKey,
  licenseType,
  isActivating,
  isDeactivating,
  error,
  setLicenseKey,
  setLicenseType,
  onActivate,
  onDeactivate,
}: LicenseStatusCardProps) {
  const isActive = license?.is_active ?? false;
  const isDevKey = license?.is_dev_key ?? false;
  const supportExpired = isSupportExpired(license?.supported_until ?? null);

  return (
    <Card className="p-6 border border-gray-100">
      <div className="flex items-center gap-3 mb-4">
        <div className={`p-2 rounded-lg ${isActive ? (isDevKey ? 'bg-purple-100' : 'bg-green-100') : 'bg-gray-100'}`}>
          <StarIcon
            className={`w-5 h-5 ${isActive ? (isDevKey ? 'text-purple-600' : 'text-green-600') : 'text-gray-400'}`}
          />
        </div>
        <div>
          <h2 className="text-lg font-semibold">{__('License Status', 'supercharger')}</h2>
          <Badge
            className={
              isActive
                ? isDevKey
                  ? 'bg-purple-100 text-purple-800'
                  : 'bg-green-100 text-green-800'
                : 'bg-gray-100 text-gray-800'
            }
          >
            {isActive ? (isDevKey ? __('PRO Active (DEV)', 'supercharger') : __('PRO Active', 'supercharger')) : __('Free Version', 'supercharger')}
          </Badge>
        </div>
      </div>

      {error && <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">{error}</div>}

      {isActive && license ? (
        <div className="space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <InfoBlock
              label={__('License Type', 'supercharger')}
              value={license.source === 'lemonsqueezy' ? __('Direct License (LemonSqueezy)', 'supercharger') : __('Envato (ThemeForest)', 'supercharger')}
            />
            <InfoBlock label={__('Domain', 'supercharger')} value={license.domain} />
            <InfoBlock label={__('Activated', 'supercharger')} value={formatSupportDate(license.activated_at) || __('N/A', 'supercharger')} />
            <InfoBlock
              label={__('Support Until', 'supercharger')}
              value={
                license.supported_until
                  ? formatSupportDate(license.supported_until) || __('N/A', 'supercharger')
                  : license.source === 'lemonsqueezy'
                  ? __('Lifetime', 'supercharger')
                  : __('N/A', 'supercharger')
              }
              warning={supportExpired}
            />
          </div>

          {supportExpired && (
            <div className="p-3 bg-amber-50 border border-amber-200 rounded-lg text-amber-700 text-sm">
              {__("Your support has expired. You can continue using the plugin, but won't receive updates or support.", 'supercharger')}
            </div>
          )}

          {license.is_dev_domain && (
            <div className="p-3 bg-brand-50 border border-brand-200 rounded-lg text-brand-700 text-sm">
              {__("Development domain detected. This activation doesn't count towards your license limit.", 'supercharger')}
            </div>
          )}

          <div className="pt-4 border-t">
            <Button variant="destructive" size="sm" onClick={onDeactivate} disabled={isDeactivating}>
              {isDeactivating ? __('Deactivating...', 'supercharger') : __('Deactivate License', 'supercharger')}
            </Button>
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          {license?.was_deactivated && license.deactivation_info && (
            <DeactivationNotice info={license.deactivation_info} />
          )}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <Button
              variant={licenseType === 'envato' ? 'default' : 'outline'}
              onClick={() => setLicenseType('envato')}
              className="h-auto p-4 flex flex-col items-start"
            >
              <div className="flex items-center gap-2 mb-1">
                <GlobeAltIcon className="w-4 h-4" />
                <span className="font-medium">{__('Envato License', 'supercharger')}</span>
              </div>
              <span className="text-xs opacity-75">{__('From ThemeForest theme purchase', 'supercharger')}</span>
            </Button>
            <Button
              variant={licenseType === 'lemonsqueezy' ? 'default' : 'outline'}
              onClick={() => setLicenseType('lemonsqueezy')}
              className="h-auto p-4 flex flex-col items-start"
            >
              <div className="flex items-center gap-2 mb-1">
                <KeyIcon className="w-4 h-4" />
                <span className="font-medium">{__('Direct License', 'supercharger')}</span>
              </div>
              <span className="text-xs opacity-75">{__('Standalone purchase', 'supercharger')}</span>
            </Button>
          </div>
          <div>
            <Label htmlFor="license-key">{licenseType === 'envato' ? __('Envato Purchase Code', 'supercharger') : __('License Key', 'supercharger')}</Label>
            <Input
              id="license-key"
              placeholder="XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX"
              value={licenseKey}
              onChange={e => setLicenseKey(e.target.value)}
              className="mt-1"
            />
            <p className="text-sm text-gray-500 mt-1">
              {licenseType === 'envato'
                ? __('Enter your theme purchase code from ThemeForest', 'supercharger')
                : __('Enter your license key from your purchase confirmation', 'supercharger')}
            </p>
          </div>
          <Button onClick={onActivate} disabled={!licenseKey || isActivating} className="w-full">
            {isActivating ? __('Activating...', 'supercharger') : __('Activate PRO License', 'supercharger')}
          </Button>
        </div>
      )}
    </Card>
  );
}

function InfoBlock({ label, value, warning = false }: { label: string; value: string; warning?: boolean }) {
  return (
    <div>
      <Label className="text-sm text-gray-600">{label}</Label>
      <p className={`font-medium ${warning ? 'text-amber-600' : ''}`}>
        {value}
        {warning && ' ' + __('(Expired)', 'supercharger')}
      </p>
    </div>
  );
}

function DeactivationNotice({ info }: { info: DeactivationInfo }) {
  const reasonMessages: Record<string, { title: string; description: string }> = {
    deactivated: {
      title: __('License Deactivated', 'supercharger'),
      description: __('Your PRO license was deactivated. Please reactivate to restore PRO features.', 'supercharger'),
    },
    expired: {
      title: __('License Expired', 'supercharger'),
      description: __('Your PRO license has expired. Please renew or enter a new license key.', 'supercharger'),
    },
    revoked: {
      title: __('License Revoked', 'supercharger'),
      description: __('Your license was revoked. Please contact support if you believe this is an error.', 'supercharger'),
    },
  };

  const message = reasonMessages[info.reason] || reasonMessages.deactivated;
  const sourceLabel = info.source === 'lemonsqueezy' ? __('Direct License', 'supercharger') : __('Envato', 'supercharger');

  return (
    <div className="p-4 bg-amber-50 border border-amber-200 rounded-lg">
      <div className="flex items-start gap-3">
        <ExclamationTriangleIcon className="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" />
        <div className="flex-1">
          <h3 className="font-medium text-amber-800">{message.title}</h3>
          <p className="text-sm text-amber-700 mt-1">{message.description}</p>
          <div className="mt-2 text-xs text-amber-600 space-y-0.5">
            <p>
              {__('Previous license:', 'supercharger')} {info.previous_key} ({sourceLabel})
            </p>
            <p>{__('Deactivated:', 'supercharger')} {formatSupportDate(info.deactivated_at) || __('Unknown', 'supercharger')}</p>
          </div>
        </div>
      </div>
    </div>
  );
}
