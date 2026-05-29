/**
 * SUPERCHARGER Post Sidebar Panel
 *
 * Main component for the SUPERCHARGER sidebar in Gutenberg editor.
 *
 * @package Supercharger
 */

import { __ } from '@wordpress/i18n';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/edit-post';
import { useSelect } from '@wordpress/data';
import { PanelBody, Spinner } from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';

import StatusSection from './components/StatusSection.js';
import ExclusionSection from './components/ExclusionSection.js';
import AutoInsertSection from './components/AutoInsertSection.js';
import ActionsSection from './components/ActionsSection.js';
import OverrideSection from './components/OverrideSection/index.js';
import usePostStatus from './hooks/usePostStatus.js';

/**
 * SUPERCHARGER Sidebar Panel Component
 */
const SuperchargerSidebarPanel = () => {
  const postId = useSelect(select => select('core/editor').getCurrentPostId(), []);
  const postType = useSelect(select => select('core/editor').getCurrentPostType(), []);

  const {
    status,
    overrides,
    isLoading,
    error,
    lastResult,
    clearResult,
    refetch,
    setExclusion,
    setAutoInsert,
    triggerIndexing,
    triggerGeneration,
    saveOverride,
    deleteOverride,
    clearIndexing,
    clearGeneration,
  } = usePostStatus(postId);

  // Check if this post type should show the sidebar.
  const enabledPostTypes = window.superchargerEditor?.metaboxPostTypes || ['post'];
  const isEnabled = enabledPostTypes.includes(postType);

  if (!isEnabled) {
    return null;
  }

  const sidebarIcon = (
    <svg width="20" height="20" viewBox="-2 -2 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
      <clipPath id="supercharger-sidebar-icon">
        <rect width="24" height="24" rx="7.5" />
      </clipPath>
      <g clipPath="url(#supercharger-sidebar-icon)">
        <path
          d="m24 24h-24v-24h24zm-11.9072-16.35547c-.1957-.22813-.4227-.43756-.6836-.62598-.9331-.67909-2.20878-1.01855-3.82619-1.01855-1.07808.00002-2.01359.15058-2.80664.45117-.79316.30068-1.40566.7364-1.83594 1.30664-.43005.56498-.6419 1.24678-.63672 2.04492-.00515.91227.28448 1.66397.87012 2.25487.5858.5858 1.47826.9874 2.67578 1.2051l2.08398.3965c.49749.0933.86248.2238 1.09571.3896.23315.1607.3531.3752.3584.6446-.00519.3006-.16101.5422-.4668.7236-.30576.1814-.70237.2724-1.18945.2725-.53915 0-.98275-.1147-1.33008-.3428-.3473-.2281-.56257-.5597-.64551-.9951l-3.75586.0937c.14005 1.1818.70001 2.1251 1.67969 2.8301.98497.6998 2.33059 1.0498 4.03613 1.0498 1.06776 0 2.01636-.1663 2.84568-.4981.6524-.265 1.1945-.615 1.6289-1.0468.3047.2909.6439.5487 1.0225.7676.902.5183 1.9835.7773 3.2432.7773 1.1195-.0001 2.0866-.2021 2.9003-.6064.819-.4096 1.4543-.9827 1.9053-1.7188.4561-.7361.702-1.5972.7383-2.582h-3.5537c-.0466.4197-.1579.7778-.334 1.0732-.1762.2903-.4021.5108-.6768.6611-.2695.1504-.581.2256-.9335.2256-.4405 0-.8266-.1217-1.1582-.3652-.3318-.2488-.5908-.6146-.7774-1.0967-.1814-.4872-.2724-1.0832-.2725-1.7881 0-.705.0911-1.2965.2725-1.7734.1866-.48201.4456-.84526.7774-1.08888.3316-.24865.7177-.37298 1.1582-.37304.5443 0 .9853.17415 1.3222.52148.3421.34732.5495.82684.6221 1.43844h3.5537c-.0259-.97965-.2718-1.83283-.7383-2.55855-.4613-.73092-1.1045-1.29615-1.9287-1.69532-.819-.39912-1.7807-.59858-2.8848-.59863-1.2493 0-2.3255.25897-3.2275.77734-.4214.24358-.7969.5332-1.1279.86719zm-4.43948.96094c.33692.00001.63273.05686.88672.1709.25903.10885.46925.26208.62988.45898.16041.1916.25861.41168.29492.66016l1.29396-.03516c.0556-.17079.1232-.34969.207-.54004-.2516.5787-.4149 1.21199-.4922 1.89939-.24-.0676-.49568-.1286-.76755-.1806l-2.30175-.4356c-.50281-.1037-.85282-.241-1.04981-.4121-.19174-.171-.28543-.37323-.28027-.60644-.00518-.30065.14536-.53957.45117-.71582.31104-.17626.68729-.26367 1.12793-.26367zm3.49118.3418c-.0544.10411-.105.21042-.1533.31835.0464-.10252.0962-.20897.1533-.31835.0548-.10432.1128-.20565.1729-.30469-.0599.0991-.1181.20042-.1729.30469zm.2051-.3584c.0552-.08871.1124-.17532.1719-.25977-.0593.08457-.1168.17097-.1719.25977zm.2149-.32032c.0529-.07302.1079-.14407.164-.21386-.056.0699-.1113.14072-.164.21386z"
          fill="currentColor"
        />
      </g>
    </svg>
  );

  return (
    <>
      <PluginSidebarMoreMenuItem target="supercharger-sidebar" icon={sidebarIcon}>
        {__('Supercharger', 'supercharger')}
      </PluginSidebarMoreMenuItem>
      <PluginSidebar name="supercharger-sidebar" title={__('Supercharger', 'supercharger')} icon={sidebarIcon}>
        {isLoading && !status ? (
          <div style={{ padding: '20px', textAlign: 'center' }}>
            <Spinner />
          </div>
        ) : error ? (
          <PanelBody>
            <p style={{ color: '#d63638' }}>
              {__('Error loading status:', 'supercharger')} {error}
            </p>
          </PanelBody>
        ) : (
          <>
            <StatusSection
              status={status}
              isLoading={isLoading}
              onClearIndexing={clearIndexing}
              onClearGeneration={clearGeneration}
            />

            <ExclusionSection excluded={status?.excluded} onExclusionChange={setExclusion} isLoading={isLoading} />

            <AutoInsertSection
              modules={status?.auto_insert}
              onChange={setAutoInsert}
              isLoading={isLoading}
            />

            <ActionsSection
              status={status}
              onIndex={triggerIndexing}
              onGenerate={triggerGeneration}
              isLoading={isLoading}
              error={error}
              onRefresh={refetch}
            />

            {window.superchargerEditor?.enableOverride && !status?.excluded?.generation && (
              <OverrideSection
                overrides={overrides}
                onSave={saveOverride}
                onDelete={deleteOverride}
                isLoading={isLoading}
                defaultCollapsed={window.superchargerEditor?.overrideCollapsed ?? true}
              />
            )}
          </>
        )}
      </PluginSidebar>
    </>
  );
};

export default SuperchargerSidebarPanel;
