// Centralised access to the "Upgrade to PRO" call-to-action.

import { useNavigate, useLocation } from 'react-router-dom';
import { useGetConfigQuery } from '@/store/api/config';
import { WP_Data } from './wp-data';

/**
 * The external buy page. Single source of truth lives in PHP via the
 * `supercharger_upgrade_url` filter, exposed on window.superchargerAdmin.urls.upgrade.
 */
export function getExternalUpgradeUrl(): string {
  return WP_Data.urls?.upgrade;
}

/**
 * Hook returning the click handler every "Upgrade" CTA / lock icon
 * should use.
 */
export function useUpgradeAction(): () => void {
  const navigate = useNavigate();
  const location = useLocation();
  const { data: config } = useGetConfigQuery();
  const hasPro = !!config?.hasPro;

  return () => {
    const onProLicense = location.pathname.startsWith('/pro-license');
    if (hasPro && !onProLicense) {
      navigate('/pro-license');
      return;
    }
    window.open(getExternalUpgradeUrl(), '_blank', 'noopener');
  };
}
