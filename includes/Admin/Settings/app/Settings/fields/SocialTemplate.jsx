import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { EyeIcon } from '../../Shell/icons';
import './Social/templates.css';

const TAGS = ['{title}', '{content}', '{url}', '{tags}'];

// Same steps as SocialHelper::social_share_content_template_structure(): each tag on its own line, cut to the limit.
const X_LINK = 23;
const xLen = (text) => [...text].reduce((n, ch) => n + (ch.codePointAt(0) > 0x10ff ? 2 : 1), 0);
export const buildText = (template, post, limit, isX = false) => {
    const len = isX ? xLen : (text) => [...text].length;
    const cut = (text, max) => [...text].slice(0, Math.max(0, max)).join('');
    const put = (text, tag, value) => text.split(tag).join(value ? '::::' + value + '::::' : '');
    let budget = parseInt(limit, 10) || 0;
    let out = template || '';
    if (post.url && out.includes('{url}')) {
        budget -= isX ? X_LINK : len(post.url);
        out = put(out, '{url}', post.url);
    }
    out = put(out, '{url}', '');
    if (post.title && out.includes('{title}')) {
        const title = cut(post.title, budget);
        budget -= len(title);
        out = put(out, '{title}', title);
    }
    out = put(out, '{title}', '');
    if (post.tags && out.includes('{tags}')) {
        let tags = '';
        for (const tag of post.tags.split('#')) {
            if (!tag.trim()) {
                continue;
            }
            budget -= len('#' + tag.trim() + ' ');
            if (budget <= 0) {
                break;
            }
            tags += '#' + tag.trim() + ' ';
        }
        out = put(out, '{tags}', tags);
    }
    out = put(out, '{tags}', '');
    if (post.desc && out.includes('{content}')) {
        const desc = len(post.desc) > budget ? (budget > 3 ? cut(post.desc, budget - 3) + '...' : '') : post.desc;
        out = put(out, '{content}', desc);
    }
    out = put(out, '{content}', '');
    return out.replace(/^:+|:+$/g, '').split('::::').join('\n').trim();
};

const SAMPLE = {
    title: __('How to schedule posts with SchedulePress', 'wp-scheduled-posts'),
    excerpt: __('A 5-minute guide to setting up automatic publishing on your WordPress site.', 'wp-scheduled-posts'),
    content: __('Scheduling posts saves hours every week. In this guide you set up your first schedule, connect your social profiles and let SchedulePress share each post the moment it goes live.', 'wp-scheduled-posts'),
};

/**
 * The template field on Social Templates: the template text, tags to add, and how a sample post would read.
 * Saved value and format are unchanged (`social_templates.<network>.template_structure`).
 */
const SocialTemplate = (props) => {
    const { name, id, label, help, onChange, network, network_label: networkLabel, limit_name: limitName, limit_default: limitDefault, context } = props;
    const input = useRef(null);
    const fallback = props.default || '{title}{content}{url}{tags}';
    const value = typeof props.value === 'string' ? props.value : fallback;
    const group = context?.values?.social_templates?.[network] || {};
    const limit = parseInt(group[limitName] ?? limitDefault, 10) || 0;
    const profile = (context?.values?.[network + '_profile_list'] || [])[0];

    const save = (next) => onChange({ target: { type: 'text', name, value: next } });
    const addTag = (tag) => {
        const el = input.current;
        const start = el ? el.selectionStart ?? value.length : value.length;
        const end = el ? el.selectionEnd ?? value.length : value.length;
        save(value.slice(0, start) + tag + value.slice(end));
        window.requestAnimationFrame(() => {
            if (input.current) {
                input.current.focus();
                input.current.setSelectionRange(start + tag.length, start + tag.length);
            }
        });
    };

    // Pinterest sends {title} as the Pin title and {url} as the Pin link; Medium adds no hashtags to the story.
    const desc = group.content_source === 'content' ? SAMPLE.content : SAMPLE.excerpt;
    const tags = '#WordPress #Scheduling' + (group.is_category_as_tags ? ' #Tutorials' : '');
    const url = window.location.origin + '/how-to-schedule-posts/';
    const isPin = network === 'pinterest';
    const text = buildText(isPin ? value.split('{title}').join('').split('{url}').join('') : value, {
        title: SAMPLE.title,
        desc,
        url,
        tags: network === 'medium' ? '' : tags,
    }, limit, network === 'twitter');
    // X counts every link as 23 characters.
    const count = network === 'twitter' ? xLen(text.split(url).join('x'.repeat(X_LINK))) : [...text].length;
    const unknown = (value.match(/\{[^{}]*\}/g) || []).filter((tag) => !TAGS.includes(tag));
    const linkOnly = network === 'facebook' && group.content_type === 'link';
    const tagNames = {
        '{title}': __('Post title', 'wp-scheduled-posts'),
        '{content}': group.content_source === 'content' ? __('Post content', 'wp-scheduled-posts') : __('Excerpt', 'wp-scheduled-posts'),
        '{url}': __('Post link', 'wp-scheduled-posts'),
        '{tags}': __('Hashtags', 'wp-scheduled-posts'),
    };

    return (
        <div className="wpsp-tpl-editor">
            <div className="wpsp-tpl-edit">
                <div className="wpsp-tpl-label">
                    <label htmlFor={id}>{label}</label>
                    {value !== fallback && (
                        <button type="button" className="wpsp-tpl-reset" onClick={() => save(fallback)}>
                            {__('Use default', 'wp-scheduled-posts')}
                        </button>
                    )}
                </div>
                {help && <p className="wpsp-tpl-help" id={id + '-help'}>{help}</p>}
                <input
                    ref={input}
                    id={id}
                    type="text"
                    className="wpsp-tpl-input"
                    value={value}
                    onChange={(e) => save(e.target.value)}
                    aria-describedby={id + '-help'}
                    spellCheck={false}
                />
                <div className="wpsp-tpl-tags" role="group" aria-label={__('Add a tag', 'wp-scheduled-posts')}>
                    {TAGS.map((tag) => (
                        <button type="button" key={tag} className="wpsp-tpl-tag" onClick={() => addTag(tag)} title={tagNames[tag]}>
                            <code>{tag}</code>
                            <span>{tagNames[tag]}</span>
                        </button>
                    ))}
                </div>
                {!value.trim() && (
                    <p className="wpsp-tpl-warn" role="alert">{__('The template is empty, so posts are shared without text.', 'wp-scheduled-posts')}</p>
                )}
                {unknown.length > 0 && (
                    <p className="wpsp-tpl-warn" role="alert">
                        {/* translators: %s: unknown tags such as {excerpt} */}
                        {sprintf(__('%s is not a tag SchedulePress knows, so it is shared as typed.', 'wp-scheduled-posts'), unknown.join(', '))}
                    </p>
                )}
            </div>
            <div className="wpsp-tpl-preview">
                <div className="wpsp-tpl-preview-h">
                    <EyeIcon />
                    <span>{__('Preview with a sample post', 'wp-scheduled-posts')}</span>
                    {!linkOnly && limit > 0 && (
                        <span className={'wpsp-tpl-count' + (count > limit ? ' is-over' : '')}>
                            {sprintf('%1$s / %2$s', count.toLocaleString(), limit.toLocaleString())}
                        </span>
                    )}
                </div>
                <div className="wpsp-tpl-post">
                    <div className="wpsp-tpl-author">
                        {profile?.thumbnail_url ? <img src={profile.thumbnail_url} alt="" /> : <span className="wpsp-tpl-avatar" aria-hidden="true">{(networkLabel || '?').charAt(0)}</span>}
                        <div>
                            <b>{profile?.name || sprintf(/* translators: %s: network name */ __('Your %s profile', 'wp-scheduled-posts'), networkLabel)}</b>
                            <small>{__('Shared by SchedulePress', 'wp-scheduled-posts')}</small>
                        </div>
                    </div>
                    {linkOnly ? (
                        <p className="wpsp-tpl-note">{__('Content Type is Link: Facebook shares only the link preview, so this template is not used.', 'wp-scheduled-posts')}</p>
                    ) : (
                        <div className="wpsp-tpl-text">{text || <em>{__('No text', 'wp-scheduled-posts')}</em>}</div>
                    )}
                    {isPin && !linkOnly && (
                        <p className="wpsp-tpl-note">
                            {value.includes('{title}') && <>{__('Pin title:', 'wp-scheduled-posts')} <b>{SAMPLE.title}</b><br /></>}
                            {value.includes('{url}') ? <>{__('Pin link:', 'wp-scheduled-posts')} <b>{url}</b></> : __('No Pin link: add {url} to link the Pin to the post.', 'wp-scheduled-posts')}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
};

export default SocialTemplate;
