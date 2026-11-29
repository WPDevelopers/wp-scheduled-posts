import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SweetAlertProMsg } from '../ToasterMsg';
import DashModal, { ModalHead } from './Social/DashModal';
import './hub.css';

const Svg = ({ children, size = 18 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        {children}
    </svg>
);
const ICONS = {
    bolt: <Svg><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" /></Svg>,
    alert: <Svg><circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="12" /><line x1="12" y1="16" x2="12.01" y2="16" /></Svg>,
};
const PlayIcon = () => <Svg size={14}><polygon points="6 4 20 12 6 20 6 4" fill="currentColor" /></Svg>;

/**
 * Advanced Schedule / Missed Schedule on Scheduling Hub: one card with the on/off switch, what it does,
 * docs links and the walkthrough video (opened in a window, so YouTube loads only when asked).
 * Saved value unchanged: `true` / `false` under the field's name. In Free (`is_pro`) the switch opens the Pro popup.
 */
const HubFeature = (props) => {
    const { name, id, label, sub_title: subTitle, description, docs = [], video, icon, value, onChange, is_pro: locked } = props;
    const [watching, setWatching] = useState(false);
    const on = !locked && (value === true || value === 1 || value === '1' || value === 'true');

    const toggle = () => {
        if (locked) {
            SweetAlertProMsg();
            return;
        }
        onChange({ target: { type: 'toggle', name, value: !on } });
    };

    return (
        <div className={'wpsp-hub-feature' + (on ? ' is-on' : '')}>
            <div className="wpsp-hub-feature-head">
                <span className="wpsp-hub-feature-icon">{ICONS[icon] || ICONS.bolt}</span>
                <div className="wpsp-hub-feature-title">
                    <h3 id={id + '-title'}>
                        {label}
                        {locked && <span className="wpsp-hub-pro">{__('Pro', 'wp-scheduled-posts')}</span>}
                        <span className={'wpsp-hub-state' + (on ? ' is-on' : '')}>
                            {on ? __('Enabled', 'wp-scheduled-posts') : __('Disabled', 'wp-scheduled-posts')}
                        </span>
                    </h3>
                    <p id={id + '-sub'}>{subTitle}</p>
                </div>
                <button
                    type="button"
                    id={id}
                    role="switch"
                    aria-checked={on}
                    aria-labelledby={id + '-title'}
                    aria-describedby={id + '-sub'}
                    className="wpsp-hub-switch"
                    onClick={toggle}
                >
                    <span />
                </button>
            </div>
            {description && <p className="wpsp-hub-feature-desc" dangerouslySetInnerHTML={{ __html: description }} />}
            <div className="wpsp-hub-feature-foot">
                {video && (
                    <button type="button" className="wpsp-hub-btn is-primary" onClick={() => setWatching(true)}>
                        <PlayIcon />
                        {__('Watch video', 'wp-scheduled-posts')}
                    </button>
                )}
                {docs.length > 0 && (
                    <span className="wpsp-hub-docs">
                        {__('Docs:', 'wp-scheduled-posts')}
                        {docs.map((doc, i) => (
                            <a key={i} href={doc.link} target="_blank" rel="noopener noreferrer">
                                {doc.text}
                                <span className="screen-reader-text"> {__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
                            </a>
                        ))}
                    </span>
                )}
            </div>
            {video && (
                <DashModal isOpen={watching} onRequestClose={() => setWatching(false)} size="lg">
                    {/* translators: %s: feature name such as Advanced Schedule */}
                    <ModalHead title={sprintf(__('%s: video walkthrough', 'wp-scheduled-posts'), label)} onClose={() => setWatching(false)} />
                    <div className="wpsp-hub-video">
                        <iframe src={video} title={label} allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen />
                    </div>
                </DashModal>
            )}
        </div>
    );
};

export default HubFeature;
