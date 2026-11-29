import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ThemeToggle } from '../Shell/PageHeader';
import { getTheme, applyTheme } from '../Shell/theme';
import { proFeatures } from '../Shell/proFeatures';
import {
    ArrowLeftIcon, ArrowRightIcon, CalendarIcon, CheckIcon, ClockIcon, CrownIcon, AlertIcon,
    RefreshIcon, BellOffIcon, ShareIcon, SparkIcon, EditIcon,
} from '../Shell/icons';
import illustration from './illustration';

const steps = () => [
    __('Welcome', 'wp-scheduled-posts'),
    __('Platforms & Schedule', 'wp-scheduled-posts'),
    __('Pro & Connect', 'wp-scheduled-posts'),
];

const ProTag = () => <span className="wpsp-ob-tag is-pro">{__('Pro', 'wp-scheduled-posts')}</span>;
const FreeTag = () => <span className="wpsp-ob-tag is-free">{__('Free', 'wp-scheduled-posts')}</span>;

const Welcome = ({ headingRef }) => (
    <div className="wpsp-ob-s1">
        <div>
            <span className="wpsp-ob-badge"><span className="wpsp-ob-badge-dot" />{__('Setup · 2 minutes', 'wp-scheduled-posts')}</span>
            <h1 className="wpsp-ob-title" ref={headingRef} tabIndex="-1">
                {__('Welcome to', 'wp-scheduled-posts')}<br /><span>SchedulePress</span>
            </h1>
            <p className="wpsp-ob-lead">{__('Schedule your WordPress posts and share them to your social profiles, all from one place, without leaving your editor.', 'wp-scheduled-posts')}</p>
            <ul className="wpsp-ob-feats">
                <li><span className="wpsp-ob-ic"><CalendarIcon /></span><span><strong>{__('Smart Scheduling', 'wp-scheduled-posts')}</strong>{__('Publish on any date; Pro adds unpublish and republish', 'wp-scheduled-posts')}</span></li>
                <li><span className="wpsp-ob-ic"><ShareIcon /></span><span><strong>{__('Social Sharing', 'wp-scheduled-posts')}</strong>{__('Facebook, X, LinkedIn, Threads and more', 'wp-scheduled-posts')}</span></li>
                <li><span className="wpsp-ob-ic"><SparkIcon /></span><span><strong>{__('AI Captions', 'wp-scheduled-posts')}</strong>{__('A caption for each network, written with your OpenAI key', 'wp-scheduled-posts')}</span></li>
            </ul>
        </div>
        {/* fixed markup shipped with the plugin (illustration.js) */}
        <div className="wpsp-ob-illus" dangerouslySetInnerHTML={{ __html: illustration }} />
    </div>
);

const Platforms = ({ headingRef, networks }) => (
    <div>
        <h2 className="wpsp-ob-h2" ref={headingRef} tabIndex="-1">{__('Platforms & Scheduling', 'wp-scheduled-posts')}</h2>
        <p className="wpsp-ob-sub">{__('SchedulePress handles where and when your content gets published.', 'wp-scheduled-posts')}</p>
        <div className="wpsp-ob-s2">
            <section>
                <h3 className="wpsp-ob-label"><ShareIcon />{__('Social platforms', 'wp-scheduled-posts')}</h3>
                <ul className="wpsp-ob-plats">
                    {networks.map((n) => (
                        <li key={n.key}>
                            <img src={n.logo} alt="" />
                            <span>{n.label}</span>
                            {n.pro ? <ProTag /> : <FreeTag />}
                        </li>
                    ))}
                </ul>
            </section>
            <section>
                <h3 className="wpsp-ob-label"><ClockIcon />{__('Scheduling modes', 'wp-scheduled-posts')}</h3>
                <ul className="wpsp-ob-modes">
                    <li><span className="wpsp-ob-ic"><ClockIcon /></span><span><strong>{__('Auto Publish', 'wp-scheduled-posts')}</strong>{__('Pick a date and time; the post goes live on its own.', 'wp-scheduled-posts')}</span></li>
                    <li><span className="wpsp-ob-ic"><BellOffIcon /></span><span><strong>{__('Auto Unpublish', 'wp-scheduled-posts')} <ProTag /></strong>{__('The post goes back to draft on a set date, for time-limited offers and events.', 'wp-scheduled-posts')}</span></li>
                    <li><span className="wpsp-ob-ic is-ok"><RefreshIcon /></span><span><strong>{__('Auto Republish', 'wp-scheduled-posts')} <ProTag /></strong>{__('Bring an older post back with a new date.', 'wp-scheduled-posts')}</span></li>
                    <li><span className="wpsp-ob-ic"><EditIcon /></span><span><strong>{__('Advanced Schedule', 'wp-scheduled-posts')} <ProTag /></strong>{__('Schedule changes to a live post; it stays published until they go out.', 'wp-scheduled-posts')}</span></li>
                </ul>
            </section>
        </div>
        <p className="wpsp-ob-note"><AlertIcon />{__('Every network above is free with one profile each. Pro adds Google Business Profile and more than one profile per network.', 'wp-scheduled-posts')}</p>
    </div>
);

const Connect = ({ headingRef, isPro, upgradeUrl, licenseUrl, socialUrl, dashboardUrl, connect }) => (
    <div>
        <h2 className="wpsp-ob-h2" ref={headingRef} tabIndex="-1">{isPro ? __('Pro & Connect', 'wp-scheduled-posts') : __('Unlock More & Connect', 'wp-scheduled-posts')}</h2>
        <p className="wpsp-ob-sub">{isPro
            ? __('Check your license and connect your first social profile to start sharing.', 'wp-scheduled-posts')
            : __('See what Pro adds and connect your first social profile to start sharing.', 'wp-scheduled-posts')}</p>
        <div className="wpsp-ob-s3">
            <div className="wpsp-ob-pro">
                <div className="wpsp-ob-pro-hd">
                    <span className="wpsp-ob-crown"><CrownIcon /></span>
                    <span>
                        <strong>{__('SchedulePress Pro', 'wp-scheduled-posts')}</strong>
                        <small>{isPro ? __('Installed on this site', 'wp-scheduled-posts') : __('Unlock full power', 'wp-scheduled-posts')}</small>
                    </span>
                </div>
                <ul className="wpsp-ob-pro-list">
                    {proFeatures().map((f) => <li key={f}>{isPro ? <CheckIcon /> : <span className="wpsp-ob-dot" />}{f}</li>)}
                </ul>
                {isPro
                    ? <a className="wpsp-ob-btn is-primary is-wide" href={licenseUrl}>{__('Go to License', 'wp-scheduled-posts')}<ArrowRightIcon /></a>
                    : <a className="wpsp-ob-btn is-primary is-wide" href={upgradeUrl} target="_blank" rel="noopener noreferrer"><CrownIcon />{__('Upgrade to Pro', 'wp-scheduled-posts')}</a>}
            </div>
            <div className="wpsp-ob-conn">
                <h3>{__('Connect a social profile', 'wp-scheduled-posts')}</h3>
                <p>{__('Link an account to start sharing posts automatically. Add more anytime from Settings.', 'wp-scheduled-posts')}</p>
                <ul>
                    {connect.map((n) => (
                        <li key={n.key}>
                            <a href={socialUrl}>
                                <img src={n.logo} alt="" />
                                <span>
                                    <strong>{sprintf(
                                        /* translators: %s: social network name */
                                        __('Connect %s', 'wp-scheduled-posts'),
                                        n.label
                                    )}</strong>
                                    <small>{n.hint}</small>
                                </span>
                                <ArrowRightIcon />
                            </a>
                        </li>
                    ))}
                </ul>
                <a className="wpsp-ob-later" href={dashboardUrl}>{__('I\'ll connect later', 'wp-scheduled-posts')} <ArrowRightIcon /></a>
            </div>
        </div>
    </div>
);

/**
 * First-run setup: three short steps from the new design. It only explains and links; it saves nothing,
 * so leaving at any point (Skip, Finish, closing the tab) is safe.
 */
const OnboardingApp = (props) => {
    const { logo, dashboard_url: dashboardUrl, upgrade_url: upgradeUrl, license_url: licenseUrl, social_url: socialUrl, is_pro: isPro, networks = [], connect = [] } = props;
    const [step, setStep] = useState(0);
    const headingRef = useRef(null);
    const moved = useRef(false);
    const labels = steps();
    const last = labels.length - 1;

    useEffect(() => applyTheme(getTheme()), []);
    // after Back/Next, screen readers and keyboard users start at the new step's heading
    useEffect(() => {
        if (moved.current && headingRef.current) {
            headingRef.current.focus();
        }
        moved.current = true;
    }, [step]);

    const go = (to) => setStep(Math.max(0, Math.min(last, to)));
    const footNote = [__('Takes about 2 minutes', 'wp-scheduled-posts'), __('Step 2 of 3', 'wp-scheduled-posts'), __('Almost done!', 'wp-scheduled-posts')][step];

    return (
        <div className="wpsp-dash wpsp-ob" data-theme={getTheme()}>
            <header className="wpsp-ob-top">
                <a className="wpsp-ob-brand" href={dashboardUrl}>
                    {logo ? <img src={logo} alt="" /> : null}
                    <span>SchedulePress</span>
                </a>
                <div className="wpsp-ob-top-right">
                    <ThemeToggle />
                    <a className="wpsp-ob-skip" href={dashboardUrl}>{__('Skip setup', 'wp-scheduled-posts')}</a>
                </div>
            </header>
            <main className="wpsp-ob-stage">
                <div className="wpsp-ob-card">
                    <nav className="wpsp-ob-steps" aria-label={__('Setup steps', 'wp-scheduled-posts')}>
                        <ol>
                            {labels.map((label, i) => (
                                <li key={label} className={(i < step ? 'is-done' : '') + (i === step ? ' is-current' : '')}>
                                    <button type="button" onClick={() => go(i)} aria-current={i === step ? 'step' : undefined}>
                                        <span className="wpsp-ob-seg"><span /></span>
                                        {label}
                                    </button>
                                </li>
                            ))}
                        </ol>
                        <span className="wpsp-ob-count">{step + 1} / {labels.length}</span>
                    </nav>
                    <div className="wpsp-ob-body" key={step}>
                        {0 === step && <Welcome headingRef={headingRef} />}
                        {1 === step && <Platforms headingRef={headingRef} networks={networks} />}
                        {2 === step && <Connect headingRef={headingRef} isPro={isPro} upgradeUrl={upgradeUrl} licenseUrl={licenseUrl} socialUrl={socialUrl} dashboardUrl={dashboardUrl} connect={connect} />}
                    </div>
                    <footer className="wpsp-ob-foot">
                        <button type="button" className="wpsp-ob-btn" onClick={() => go(step - 1)} disabled={0 === step}>
                            <ArrowLeftIcon />{__('Back', 'wp-scheduled-posts')}
                        </button>
                        <span className="wpsp-ob-foot-note"><ClockIcon />{footNote}</span>
                        {step < last
                            ? <button type="button" className="wpsp-ob-btn is-primary" onClick={() => go(step + 1)}>{0 === step ? __('Get Started', 'wp-scheduled-posts') : __('Next', 'wp-scheduled-posts')}<ArrowRightIcon /></button>
                            : <a className="wpsp-ob-btn is-primary" href={dashboardUrl}>{__('Finish Setup', 'wp-scheduled-posts')}<ArrowRightIcon /></a>}
                    </footer>
                </div>
            </main>
        </div>
    );
};

export default OnboardingApp;
