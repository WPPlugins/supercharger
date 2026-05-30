// Top stat cards section
import { Card } from '@/components/ui/card';
import { CheckCircleIcon } from '@heroicons/react/24/outline';
import { useNavigate } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';

interface StatCardsProps {
  status: 'connected' | 'not_configured' | 'error';
  providerName?: string;
}

export function StatCards({ status = 'not_configured', providerName = 'OpenAI' }: StatCardsProps) {
  const navigate = useNavigate();
  const statusLabelMap: Record<string, { label: string; colorIcon: string; color: string; bg: string }> = {
    connected: { label: __('Connected', 'supercharger'), colorIcon: 'text-brand-600', color: 'text-green-600', bg: 'bg-brand-50' },
    not_configured: {
      label: __('Not Configured', 'supercharger'),
      colorIcon: 'text-amber-600',
      color: 'text-amber-600',
      bg: 'bg-amber-100',
    },
    error: { label: __('Error', 'supercharger'), colorIcon: 'text-red-600', color: 'text-red-600', bg: 'bg-red-100' },
  };
  const statusInfo = statusLabelMap[status] || statusLabelMap.not_configured;
  return (
    <Card
      className="p-4 rounded-lg border border-gray-100 cursor-pointer transition-transform duration-200 hover:scale-[1.01]"
      onClick={() => navigate('/settings')}
    >
      <div className="flex items-start gap-3">
        <div className={`p-2 rounded-lg ${statusInfo.bg}`}>
          <CheckCircleIcon className={`w-5 h-5 ${statusInfo.colorIcon}`} />
        </div>
        <div>
          <p className="text-sm text-gray-600 mb-1">{sprintf(__('%s Status', 'supercharger'), providerName)}</p>
          <p className={`font-semibold ${statusInfo.color}`}>{statusInfo.label}</p>
        </div>
      </div>
    </Card>
  );
}
