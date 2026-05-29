// Sidebar components: AI stats, PRO upgrade, what's new
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { AIStatsCard } from '@/components/pages/dashboard/AIStatsCard';
import { ProSidebarCard } from '@/components/pages/dashboard/ProSidebarCard';
import { __ } from '@wordpress/i18n';

interface SidebarProps {
  license: 'free' | 'pro' | 'enterprise' | string;
}

export function Sidebar({ license }: SidebarProps) {
  return (
    <div className="space-y-6">
      <AIStatsCard />
      <ProSidebarCard license={license} />
      <WhatsNew />
    </div>
  );
}

function WhatsNew() {
  return (
    <Card>
      <CardHeader className="pb-3">
        <CardTitle className="text-base font-medium">{__("What's New", 'supercharger')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        <div>
          <Badge variant="secondary" className="mb-1">
            v1.0.0
          </Badge>
          <p className="text-sm text-gray-600">{__('Plugin launch - April 15, 2026', 'supercharger')}</p>
        </div>
      </CardContent>
    </Card>
  );
}
