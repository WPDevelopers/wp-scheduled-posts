import { __ } from '@wordpress/i18n';
import { CrownIcon, CheckIcon, ArrowRightIcon } from './icons';

const features = () => [
    __('Auto / Manual Scheduler', 'wp-scheduled-posts'),
    __('Missed Scheduler Handler', 'wp-scheduled-posts'),
    __('Advanced Schedule', 'wp-scheduled-posts'),
    __('Elementor Section Schedule', 'wp-scheduled-posts'),
    __('Post Unpublish & Republish', 'wp-scheduled-posts'),
    __('Active Republish Social Share', 'wp-scheduled-posts'),
    __('Enhanced Post Publishing & Sharing', 'wp-scheduled-posts'),
    __('Multiple Social Profile Connection', 'wp-scheduled-posts'),
];

// Free only. One quiet card: WordPress asks plugins to keep dashboard upgrade prompts small.
const ProPromo = ({ upgradeUrl }) => (
    <section className="wpsp-d-promo" aria-label={__('SchedulePress Pro', 'wp-scheduled-posts')}>
        <div className="wpsp-d-promo-head">
            <div className="wpsp-d-promo-title">
                <span className="wpsp-d-promo-ic"><CrownIcon /></span>
                <div>
                    <h2>{__('SchedulePress Pro Features', 'wp-scheduled-posts')} <span className="wpsp-d-protag">{__('Pro', 'wp-scheduled-posts')}</span></h2>
                    <p>{__('Unlock advanced scheduling, republishing & priority support.', 'wp-scheduled-posts')}</p>
                </div>
            </div>
            <a className="wpsp-d-promo-link" href={upgradeUrl} target="_blank" rel="noopener noreferrer">{__('View All Features', 'wp-scheduled-posts')} <ArrowRightIcon /></a>
        </div>
        <ul className="wpsp-d-promo-list">
            {features().map((f) => (
                <li key={f}><span className="wpsp-d-check"><CheckIcon /></span>{f}</li>
            ))}
        </ul>
    </section>
);

export default ProPromo;
