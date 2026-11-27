import { __ } from '@wordpress/i18n';
import { CrownIcon, ArrowRightIcon } from './icons';
import { proFeatures } from './proFeatures';

// Free only, at the bottom of the sidebar on every page except the Dashboard (which has its own Pro card).
const ProCard = ({ upgradeUrl }) => (
    <a className="wpsp-d-procard" href={upgradeUrl} target="_blank" rel="noopener noreferrer">
        <span className="wpsp-d-procard-head">
            <span className="wpsp-d-procard-ic"><CrownIcon /></span>
            <span className="wpsp-d-procard-title">{__('Unlock Pro Features', 'wp-scheduled-posts')}</span>
        </span>
        <ul>
            {proFeatures().map((f) => <li key={f}>{f}</li>)}
        </ul>
        <span className="wpsp-d-procard-btn">
            {__('Upgrade to Pro', 'wp-scheduled-posts')} <ArrowRightIcon />
            <span className="screen-reader-text">{__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
        </span>
    </a>
);

export default ProCard;
