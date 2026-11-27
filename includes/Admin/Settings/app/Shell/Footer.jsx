import { __ } from '@wordpress/i18n';
import { BookIcon, HelpIcon, BugIcon, HeartIcon } from './icons';

const LINKS = [
    { url: 'https://wpdeveloper.com/docs-category/wp-scheduled-posts/', icon: BookIcon, label: () => __('Documentation', 'wp-scheduled-posts') },
    { url: 'https://wpdeveloper.com/support/', icon: HelpIcon, label: () => __('Get Support', 'wp-scheduled-posts') },
    { url: 'https://wordpress.org/support/plugin/wp-scheduled-posts/', icon: BugIcon, label: () => __('Report a Bug', 'wp-scheduled-posts') },
    { url: 'https://wordpress.org/support/plugin/wp-scheduled-posts/reviews/', icon: HeartIcon, label: () => __('Show Your Love', 'wp-scheduled-posts') },
];

// Rasel bhai's footer bar: stays at the bottom of the window while the page scrolls.
const Footer = () => (
    <footer className="wpsp-d-foot">
        <div className="wpsp-d-foot-copy">© <b>SchedulePress</b> · WPDeveloper</div>
        <nav className="wpsp-d-foot-links" aria-label={__('Resources', 'wp-scheduled-posts')}>
            {LINKS.map(({ url, icon: Icon, label }) => (
                <a key={url} href={url} target="_blank" rel="noopener noreferrer">
                    <Icon />
                    {label()}
                    <span className="screen-reader-text">{__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
                </a>
            ))}
        </nav>
    </footer>
);

export default Footer;
