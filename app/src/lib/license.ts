/**
 * License utilities for Supercharger
 */

// License tiers in order from lowest to highest (matches PHP Licenser::ORDERED_TIERS)
export const LICENSE_TIERS = ['free', 'pro'] as const;

export type LicenseTier = (typeof LICENSE_TIERS)[number];

// License sources
export const LICENSE_SOURCES = ['envato', 'lemonsqueezy'] as const;

export type LicenseSource = (typeof LICENSE_SOURCES)[number];

// Deactivation info interface
export interface DeactivationInfo {
  reason: 'deactivated' | 'expired' | 'revoked' | 'server_unreachable' | 'server_rejected';
  deactivated_at: string;
  previous_key: string;
  source: LicenseSource | 'unknown';
}

// License status interface
export interface LicenseStatus {
  is_active: boolean;
  tier: LicenseTier;
  source: LicenseSource | '';
  domain: string;
  is_dev_domain: boolean;
  is_dev_key: boolean;
  activated_at: string | null;
  expires_at: string | null;
  supported_until: string | null;
  was_deactivated?: boolean;
  deactivation_info?: DeactivationInfo;
}

/**
 * Compare two license tiers
 * @param required Required license tier
 * @param current Current user's license tier
 * @returns Negative if current < required, 0 if equal, positive if current > required
 */
export function compareLicenses(required: string, current: string): number {
  const requiredIndex = LICENSE_TIERS.indexOf(required as LicenseTier);
  const currentIndex = LICENSE_TIERS.indexOf(current as LicenseTier);

  // Treat unknown tiers as 'free' (lowest)
  const requiredLevel = requiredIndex >= 0 ? requiredIndex : 0;
  const currentLevel = currentIndex >= 0 ? currentIndex : 0;

  return currentLevel - requiredLevel;
}

/**
 * Check if user has access to a feature/module based on license requirement
 * @param required Required license tier
 * @param current Current user's license tier
 * @returns true if user has access, false if locked
 */
export function hasLicenseAccess(required: string, current: string): boolean {
  return compareLicenses(required, current) >= 0;
}

/**
 * Check if a feature/module is locked for the current user
 * @param required Required license tier
 * @param current Current user's license tier
 * @returns true if locked, false if accessible
 */
export function isFeatureLocked(required: string, current: string): boolean {
  return !hasLicenseAccess(required, current);
}

/**
 * Check if PRO license is active
 * @param current Current user's license tier
 * @returns true if PRO
 */
export function isProActive(current: string): boolean {
  return hasLicenseAccess('pro', current);
}

/**
 * Check if user has specific license tier
 * @param licenseTier License tier to check
 * @param current Current user's license tier
 * @returns true if exact match
 */
export function hasLicenseTier(licenseTier: string, current: string): boolean {
  const normalized = licenseTier?.toLowerCase();
  return current?.toLowerCase() === normalized;
}

/**
 * Validate Envato purchase code format
 * @param code Purchase code to validate
 * @returns true if valid format
 */
export function isValidEnvatoPurchaseCode(code: string): boolean {
  // Format: xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
  return /^[\w]{8}-([\w]{4}-){3}[\w]{12}$/.test(code);
}

/**
 * Validate LemonSqueezy license key format
 * @param key License key to validate
 * @returns true if valid format
 */
export function isValidLemonSqueezyKey(key: string): boolean {
  // Format: SUPERCHARGER-XXXX-XXXX-XXXX (example)
  return /^SUPERCHARGER-[\w]{4}-[\w]{4}-[\w]{4}$/.test(key);
}

/**
 * Format support expiry date
 * @param dateString ISO date string
 * @returns Formatted date or null
 */
export function formatSupportDate(dateString: string | null): string | null {
  if (!dateString) return null;

  try {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
    });
  } catch {
    return null;
  }
}

/**
 * Check if support has expired
 * @param dateString ISO date string
 * @returns true if expired
 */
export function isSupportExpired(dateString: string | null): boolean {
  if (!dateString) return false;

  try {
    const date = new Date(dateString);
    return date < new Date();
  } catch {
    return false;
  }
}
