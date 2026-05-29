/**
 * SUPERCHARGER Gutenberg Blocks
 *
 * Central entry point for all module blocks.
 * Each module's block is imported and registered here.
 *
 * @package Supercharger
 */

import { registerBlockType, setCategories, getCategories } from '@wordpress/blocks';
import { addFilter } from '@wordpress/hooks';
import { createElement, RawHTML } from '@wordpress/element';

/**
 * Plugin icon SVG (Supercharger "SC" lettermark badge).
 * Matches the icon used in the admin menu, recolored with currentColor
 * so the badge stays visible on the light block inserter background.
 */
const pluginIcon = createElement(
  'svg',
  {
    width: 20,
    height: 20,
    viewBox: '-2 -2 28 28',
    fill: 'none',
    xmlns: 'http://www.w3.org/2000/svg',
  },
  createElement(
    'clipPath',
    { id: 'supercharger-category-icon' },
    createElement('rect', { width: 24, height: 24, rx: 7.5 })
  ),
  createElement(
    'g',
    { clipPath: 'url(#supercharger-category-icon)' },
    createElement('path', {
      d: 'm24 24h-24v-24h24zm-11.9072-16.35547c-.1957-.22813-.4227-.43756-.6836-.62598-.9331-.67909-2.20878-1.01855-3.82619-1.01855-1.07808.00002-2.01359.15058-2.80664.45117-.79316.30068-1.40566.7364-1.83594 1.30664-.43005.56498-.6419 1.24678-.63672 2.04492-.00515.91227.28448 1.66397.87012 2.25487.5858.5858 1.47826.9874 2.67578 1.2051l2.08398.3965c.49749.0933.86248.2238 1.09571.3896.23315.1607.3531.3752.3584.6446-.00519.3006-.16101.5422-.4668.7236-.30576.1814-.70237.2724-1.18945.2725-.53915 0-.98275-.1147-1.33008-.3428-.3473-.2281-.56257-.5597-.64551-.9951l-3.75586.0937c.14005 1.1818.70001 2.1251 1.67969 2.8301.98497.6998 2.33059 1.0498 4.03613 1.0498 1.06776 0 2.01636-.1663 2.84568-.4981.6524-.265 1.1945-.615 1.6289-1.0468.3047.2909.6439.5487 1.0225.7676.902.5183 1.9835.7773 3.2432.7773 1.1195-.0001 2.0866-.2021 2.9003-.6064.819-.4096 1.4543-.9827 1.9053-1.7188.4561-.7361.702-1.5972.7383-2.582h-3.5537c-.0466.4197-.1579.7778-.334 1.0732-.1762.2903-.4021.5108-.6768.6611-.2695.1504-.581.2256-.9335.2256-.4405 0-.8266-.1217-1.1582-.3652-.3318-.2488-.5908-.6146-.7774-1.0967-.1814-.4872-.2724-1.0832-.2725-1.7881 0-.705.0911-1.2965.2725-1.7734.1866-.48201.4456-.84526.7774-1.08888.3316-.24865.7177-.37298 1.1582-.37304.5443 0 .9853.17415 1.3222.52148.3421.34732.5495.82684.6221 1.43844h3.5537c-.0259-.97965-.2718-1.83283-.7383-2.55855-.4613-.73092-1.1045-1.29615-1.9287-1.69532-.819-.39912-1.7807-.59858-2.8848-.59863-1.2493 0-2.3255.25897-3.2275.77734-.4214.24358-.7969.5332-1.1279.86719zm-4.43948.96094c.33692.00001.63273.05686.88672.1709.25903.10885.46925.26208.62988.45898.16041.1916.25861.41168.29492.66016l1.29396-.03516c.0556-.17079.1232-.34969.207-.54004-.2516.5787-.4149 1.21199-.4922 1.89939-.24-.0676-.49568-.1286-.76755-.1806l-2.30175-.4356c-.50281-.1037-.85282-.241-1.04981-.4121-.19174-.171-.28543-.37323-.28027-.60644-.00518-.30065.14536-.53957.45117-.71582.31104-.17626.68729-.26367 1.12793-.26367zm3.49118.3418c-.0544.10411-.105.21042-.1533.31835.0464-.10252.0962-.20897.1533-.31835.0548-.10432.1128-.20565.1729-.30469-.0599.0991-.1181.20042-.1729.30469zm.2051-.3584c.0552-.08871.1124-.17532.1719-.25977-.0593.08457-.1168.17097-.1719.25977zm.2149-.32032c.0529-.07302.1079-.14407.164-.21386-.056.0699-.1113.14072-.164.21386z',
      fill: 'currentColor',
    })
  )
);

// Import module blocks (free modules only — Pro modules ship their own
// editor bundle from the Pro plugin and register through this same file's
// `blocks.registerBlockType` filter at runtime).
import * as aiRecommendations from '../../../modules/ai-recommendations/blocks/widget/edit.js';
import * as aiQuotePuller from '../../../modules/ai-quote-puller/blocks/widget/edit.js';

// Block configurations - metadata loaded from block.json via PHP
const blocks = [aiRecommendations, aiQuotePuller];

/**
 * Get module icon from superchargerBlocks data.
 *
 * Returns SVG string wrapped in RawHTML for Gutenberg icon.
 *
 * @param {string} moduleSlug Module slug.
 * @return {Object|null} Icon element or null.
 */
function getModuleIcon(moduleSlug) {
  const moduleData = window.superchargerBlocks?.modules?.[moduleSlug];

  if (!moduleData?.icon) {
    return null;
  }

  const icon = moduleData.icon;
  let svgString = '';

  // Check if it's a data URI or raw SVG.
  if (icon.startsWith('data:image/svg+xml;base64,')) {
    const base64 = icon.replace('data:image/svg+xml;base64,', '');
    svgString = atob(base64);
  } else if (icon.startsWith('<svg')) {
    // Raw SVG markup.
    svgString = icon;
  }

  if (!svgString) {
    return null;
  }

  // Wrap SVG in a span that prevents Gutenberg's default fill override.
  // This preserves the original stroke/fill attributes from the SVG.
  const wrappedSvg = `<span class="supercharger-block-icon" style="display:inline-flex;fill:none;">${svgString}</span>`;

  // Return icon as object with src property (WordPress accepts this format).
  return {
    src: createElement(RawHTML, null, wrappedSvg),
  };
}

// Update SUPERCHARGER category icon.
const categories = getCategories();
const updatedCategories = categories.map(category => {
  if (category.slug === 'supercharger-modules') {
    return {
      ...category,
      icon: pluginIcon,
    };
  }
  return category;
});
setCategories(updatedCategories);

// Register all blocks with edit components.
// Blocks are registered via PHP with block.json, but we need to add edit component and icon.
blocks.forEach(block => {
  if (block.name && block.settings) {
    registerBlockType(block.name, block.settings);
  }
});

/**
 * Filter to add icons and set category for SUPERCHARGER blocks.
 *
 * This filter runs when blocks are registered (both via PHP and JS).
 * It adds the module icon from superchargerBlocks data.
 */
addFilter('blocks.registerBlockType', 'supercharger/add-block-icons', (settings, name) => {
  if (!name.startsWith('supercharger/')) {
    return settings;
  }

  // Set category.
  const newSettings = {
    ...settings,
    category: 'supercharger-modules',
  };

  // Add icon from module data.
  const moduleSlug = name.replace('supercharger/', '');
  const icon = getModuleIcon(moduleSlug);

  if (icon) {
    newSettings.icon = icon;
  }

  return newSettings;
});
