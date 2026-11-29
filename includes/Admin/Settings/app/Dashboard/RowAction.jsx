import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

const TEXT = {
    publish: {
        title: __('Publish now?', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        body: __('“%s” goes live right away, ahead of its schedule. If social sharing is on for it, it is shared now too.', 'wp-scheduled-posts'),
        confirm: __('Publish now', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        done: __('“%s” is published.', 'wp-scheduled-posts'),
    },
    unschedule: {
        title: __('Take it out of the schedule?', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        body: __('“%s” goes back to draft. Nothing is deleted; you can schedule it again from the editor or the Calendar.', 'wp-scheduled-posts'),
        confirm: __('Move to draft', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        done: __('“%s” is back in drafts.', 'wp-scheduled-posts'),
    },
    reschedule: {
        title: __('Reschedule', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        body: __('Pick a new date and time for “%s” (site time).', 'wp-scheduled-posts'),
        confirm: __('Reschedule', 'wp-scheduled-posts'),
        /* translators: %s: post title */
        done: __('“%s” is rescheduled.', 'wp-scheduled-posts'),
    },
};

/**
 * Confirm window for a Dashboard row action (native <dialog>: focus stays inside, Escape closes).
 * Sends POST {restPath}/posts/{id}/{action}; the server checks the capability and that the post is still scheduled.
 */
const RowAction = ({ action, post, restPath, timezone, onClose, onDone }) => {
    const ref = useRef(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [when, setWhen] = useState('');
    const t = TEXT[action];

    useEffect(() => {
        ref.current?.showModal();
    }, []);

    const submit = (e) => {
        e.preventDefault();
        if (busy) {
            return;
        }
        setBusy(true);
        setError('');
        apiFetch({
            path: `${restPath}/posts/${post.id}/${action}`,
            method: 'POST',
            data: action === 'reschedule' ? { publish_at: when } : {},
        })
            .then(() => onDone(sprintf(t.done, post.title)))
            .catch((err) => {
                setBusy(false);
                setError(err && err.message ? err.message : __('That did not work. Reload the page and try again.', 'wp-scheduled-posts'));
            });
    };

    return (
        <dialog ref={ref} className="wpsp-d-dialog" aria-labelledby="wpsp-d-dialog-title" onClose={onClose}>
            <form onSubmit={submit}>
                <h2 id="wpsp-d-dialog-title">{t.title}</h2>
                <p>{sprintf(t.body, post.title)}</p>
                {action === 'reschedule' && (
                    <label className="wpsp-d-dialog-field">
                        <span>
                            {__('New date and time', 'wp-scheduled-posts')}
                            {timezone ? <small> ({timezone})</small> : null}
                        </span>
                        <input type="datetime-local" required value={when} onChange={(e) => setWhen(e.target.value)} />
                    </label>
                )}
                {error && <p className="wpsp-d-dialog-error" role="alert">{error}</p>}
                <div className="wpsp-d-dialog-actions">
                    <button type="button" className="wpsp-d-btn" onClick={() => ref.current?.close()} disabled={busy}>{__('Cancel', 'wp-scheduled-posts')}</button>
                    <button type="submit" className="wpsp-d-btn is-primary" disabled={busy || (action === 'reschedule' && !when)}>
                        {busy ? __('Working…', 'wp-scheduled-posts') : t.confirm}
                    </button>
                </div>
            </form>
        </dialog>
    );
};

export default RowAction;
