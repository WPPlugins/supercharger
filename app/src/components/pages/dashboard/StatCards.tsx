// Top stat cards section
import { Card } from '@/components/ui/card';
import { CheckCircleIcon } from '@heroicons/react/24/outline';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

interface StatCardsProps {
  openaiStatus: 'connected' | 'not_configured' | 'error';
}

export function StatCards({ openaiStatus = 'not_configured' }: StatCardsProps) {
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
  const status = statusLabelMap[openaiStatus] || statusLabelMap.not_configured;
  return (
    <Card
      className="p-4 rounded-lg border border-gray-100 cursor-pointer transition-transform duration-200 hover:scale-[1.01]"
      onClick={() => navigate('/settings')}
    >
      <div className="flex items-start gap-3">
        <div className={`p-2 rounded-lg ${status.bg}`}>
          <CheckCircleIcon className={`w-5 h-5 ${status.colorIcon}`} />
        </div>
        <div>
          <p className="text-sm text-gray-600 mb-1">{__('OpenAI Status', 'supercharger')}</p>
          <p className={`font-semibold ${status.color}`}>{status.label}</p>
        </div>
      </div>
    </Card>
  );
}
