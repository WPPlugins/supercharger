// Compact PRO upgrade card for sidebar with feature highlights
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import {
  SparklesIcon,
  ChartBarIcon,
  BoltIcon,
  ShieldCheckIcon,
  CheckIcon,
  EyeIcon,
  MoonIcon,
} from '@heroicons/react/24/outline';
import { __ } from '@wordpress/i18n';
import { useUpgradeAction } from '@/lib/upgrade';

interface ProSidebarCardProps {
  license: 'free' | 'pro' | 'enterprise' | string;
}

const proFeatures = [
  { icon: BoltIcon, text: () => __('12 Powerful AI Modules', 'supercharger') },
  { icon: ChartBarIcon, text: () => __('Advanced Analytics & Stats', 'supercharger') },
  { icon: EyeIcon, text: () => __('Real-Time Interactive Preview', 'supercharger') },
  { icon: MoonIcon, text: () => __('Elegant Dark Mode', 'supercharger') },
  { icon: ShieldCheckIcon, text: () => __('24/7 Priority Support', 'supercharger') },
];

export function ProSidebarCard({ license }: ProSidebarCardProps) {
  const isPro = license !== 'free';
  const handleUpgrade = useUpgradeAction();

  return (
    <Card className="relative overflow-hidden border-purple-200 bg-gradient-to-br from-purple-50 via-white to-brand-50">
      {/* Decorative gradient orb */}
      <div className="absolute -top-10 -right-10 w-32 h-32 bg-gradient-to-br from-purple-400/20 to-brand-400/20 rounded-full blur-2xl" />

      <CardHeader className="relative pb-3">
        <CardTitle className="text-base font-medium flex items-center gap-2">
          <div className="p-1.5 bg-gradient-to-br from-purple-500 to-brand-500 rounded-lg">
            <SparklesIcon className="w-4 h-4 text-white" />
          </div>
          {isPro ? __('Unlimited PRO', 'supercharger') : __('Upgrade to PRO', 'supercharger')}
        </CardTitle>
      </CardHeader>

      <CardContent className="relative">
        <p className="text-sm text-gray-600 mb-4">
          {isPro
            ? __('Thank you for being with us! Enjoy all the benefits of PRO version.', 'supercharger')
            : __('Unlock the full power of Supercharger', 'supercharger')}
        </p>

        <ul className="space-y-2 mb-4">
          {proFeatures.map((feature, i) => (
            <li key={i} className="flex items-center gap-2 text-sm text-gray-700">
              <div className="flex-shrink-0 w-4 h-4 rounded-full bg-gradient-to-br from-purple-500 to-brand-500 flex items-center justify-center">
                <CheckIcon className="w-2.5 h-2.5 text-white" strokeWidth={3} />
              </div>
              {feature.text()}
            </li>
          ))}
        </ul>

        {!isPro && (
          <Button
            type="button"
            size="sm"
            onClick={handleUpgrade}
            className="w-full bg-gradient-to-r from-purple-500 to-brand-500 hover:from-purple-600 hover:to-brand-600 text-white hover:text-white shadow-md"
          >
            {__('Get PRO Access', 'supercharger')}
          </Button>
        )}
      </CardContent>
    </Card>
  );
}
