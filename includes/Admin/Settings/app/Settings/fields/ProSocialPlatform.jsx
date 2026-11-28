import { __, sprintf } from '@wordpress/i18n';
import classNames from 'classnames';
import React from 'react';
import { SweetAlertProMsg, SweetAlertToaster } from '../ToasterMsg';
import PlatformCard from './Social/PlatformCard';

/**
 * The locked stand-in for a network sold with SchedulePress Pro.
 *
 * Carries none of the platform's code — just its name, logo and a way to buy
 * it. Pro replaces this card wholesale by registering the real one under the
 * same field name, so this only ever renders when nothing is serving the
 * platform.
 */
const ProSocialPlatform = (props) => {
  // @ts-ignore
  const proVersion = wpspSettingsGlobal?.pro_version;
  // @ts-ignore
  const minProVersion = wpspSettingsGlobal?.min_pro_version;

  const openUpgrade = (event) => {
    event?.preventDefault();
    event?.stopPropagation();

    // Pro is running but did not claim this platform, which means it predates
    // the release that owns it. Selling them a licence they already have would
    // be the wrong answer.
    if (proVersion) {
      SweetAlertToaster({
        type: 'error',
        title: sprintf(
          /* translators: %s: minimum required SchedulePress Pro version */
          __(
            'Update SchedulePress Pro to %s or newer to use this platform.',
            'wp-scheduled-posts'
          ),
          minProVersion
        ),
      }).fire();
      return;
    }

    SweetAlertProMsg();
  };

  return (
    <div
      className={classNames(
        'wprf-control',
        'wprf-social-profile',
        'wpsp-pro-social-platform',
        `wprf-${props.name}-social-profile`,
        props?.classes
      )}>
      <PlatformCard field={props} platform={props?.platform || String(props?.name || '').replace(/_profile_list$/, '')} locked onUpgrade={openUpgrade} lockedLabel={proVersion ? __('Update SchedulePress Pro', 'wp-scheduled-posts') : ''} />
    </div>
  );
};

export default ProSocialPlatform;
