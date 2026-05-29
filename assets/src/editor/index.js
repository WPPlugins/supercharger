/**
 * SUPERCHARGER Editor Integration
 *
 * Main entry point for Gutenberg editor integration.
 * Registers the SUPERCHARGER sidebar panel for post status management.
 *
 * @package Supercharger
 */

import { registerPlugin } from '@wordpress/plugins';
import SuperchargerSidebarPanel from './post-sidebar/index.js';

// Register the SUPERCHARGER sidebar plugin.
registerPlugin('supercharger-post-sidebar', {
  render: SuperchargerSidebarPanel,
  icon: 'superhero-alt',
});
