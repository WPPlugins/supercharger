// Banner prompting user to upgrade to PRO
import { Button } from '@/components/ui/button';
import { __ } from '@wordpress/i18n';
import { useUpgradeAction } from '@/lib/upgrade';

interface ProUpgradeBannerProps {
  license: 'free' | 'pro' | 'enterprise' | string;
}

export function ProUpgradeBanner({ license }: ProUpgradeBannerProps) {
  const handleUpgrade = useUpgradeAction();
  if (license !== 'free') return null;
  return (
    <div className="mb-6 p-6 bg-gradient-to-r from-purple-500 to-brand-600 rounded-lg text-white">
      <div className="flex items-center justify-between">
        <div>
          <h3 className="text-lg font-semibold mb-1 text-white">{__('Unlock PRO Features', 'supercharger')}</h3>
          <p className="text-purple-100">{__('Get advanced AI modules, analytics, and priority support', 'supercharger')}</p>
        </div>
        <Button type="button" variant="secondary" size="sm" onClick={handleUpgrade}>
          {__('Upgrade to PRO', 'supercharger')}
        </Button>
      </div>
    </div>
  );
}
