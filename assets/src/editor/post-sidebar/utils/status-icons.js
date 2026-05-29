/**
 * Status Icons Utility
 *
 * Gets icon configuration from localized PHP data (superchargerEditor.statusIcons).
 * This ensures consistency between PHP and JS icon rendering.
 *
 * @package Supercharger
 */

/* global superchargerEditor */

/**
 * Get SVG paths from localized data.
 *
 * @return {Object} Map of icon names to SVG path strings.
 */
const getPaths = () => {
  return superchargerEditor?.statusIcons?.paths || {};
};

/**
 * Get status configurations from localized data.
 *
 * @return {Object} Map of status keys to {icon, color} objects.
 */
const getStatuses = () => {
  return superchargerEditor?.statusIcons?.statuses || {};
};

/**
 * Get status configuration.
 *
 * @param {string} status - Status key (e.g., 'indexed', 'pending', 'error').
 * @return {Object} Configuration with icon name and color hex value.
 */
export const getStatusConfig = status => {
  const statuses = getStatuses();
  return statuses[status] || statuses.none || { icon: 'circle', color: '#787c82' };
};

/**
 * Get SVG markup for a status.
 *
 * @param {string} status - Status key.
 * @param {number} size   - Icon size in pixels.
 * @return {string} SVG markup string.
 */
export const getStatusSvg = (status, size = 16) => {
  const config = getStatusConfig(status);
  const paths = getPaths();
  const path = paths[config.icon] || paths.circle || '';

  return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="${config.color}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="${path}"/></svg>`;
};

/**
 * Get icon path by name.
 *
 * @param {string} iconName - Icon name (e.g., 'check', 'warning').
 * @return {string} SVG path data.
 */
export const getIconPath = iconName => {
  const paths = getPaths();
  return paths[iconName] || paths.circle || '';
};
