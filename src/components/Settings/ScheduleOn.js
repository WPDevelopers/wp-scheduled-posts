import { useContext, useEffect, useRef, useState } from 'react';
import { AppContext } from '../../context/AppContext';
import PublishImmediately, { PublishImmediatelyActive } from './PublishImmediately';
import { getPostPanelSettings } from '../../helper/helper';
import { syncCurrentPostStatus } from './postStatusSync';
const { DateTimePicker, Popover, Button } = wp.components;
const { __ } = wp.i18n;
const { useSelect } = wp.data;

// ─── Helpers ────────────────────────────────────────────────────────────────

const normalizeDateString = (dateString) => {
    if (!dateString || typeof dateString !== 'string') return '';
    if (dateString.includes(' ') && !dateString.includes('T')) {
        return dateString.replace(' ', 'T');
    }
    return dateString;
};

const formatDateTime = (dateString) => {
    const date = new Date(normalizeDateString(dateString));
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
};

/** The site's current time as "Y-m-dTH:i:s", not the browser's (6831). */
const siteNow = () => (window.wp?.date?.date
    ? window.wp.date.date('Y-m-d\\TH:i:s')
    : new Date().toISOString());

/** Read post date from Classic Editor DOM fields. */
const getClassicEditorDate = () => {
    const pad = (n) => String(n || 0).padStart(2, '0');
    const year  = document.getElementById('hidden_aa')?.value;
    const month = document.getElementById('hidden_mm')?.value;
    const day   = document.getElementById('hidden_jj')?.value;
    const hour  = document.getElementById('hidden_hh')?.value || '0';
    const min   = document.getElementById('hidden_mn')?.value || '0';
    if (year && month && day) {
        return `${year}-${pad(month)}-${pad(day)}T${pad(hour)}:${pad(min)}:00`;
    }
    return '';
};

// ─── Component ───────────────────────────────────────────────────────────────

const ScheduleOn = () => {
    const { state, dispatch } = useContext(AppContext);

    // Read from Gutenberg editor (safe – won't crash in other editors)
    const editorPostDate = useSelect((select) => {
        try {
            const editor = select('core/editor');
            if (editor?.getCurrentPostType?.()) {
                return normalizeDateString(editor.getEditedPostAttribute('date') || '');
            }
        } catch (e) {}
        return '';
    }, []);

    // Current post status — used to seed `isScheduled` (only `future` is truly scheduled)
    const postStatus = useSelect((select) => {
        try {
            const editor = select('core/editor');
            if (editor?.getCurrentPostType?.()) {
                return editor.getEditedPostAttribute('status') || '';
            }
        } catch (e) {}
        return (
            window?.WPSchedulePostsFree?.current_post_status ||
            window?.WPSchedulePosts?.current_post_status ||
            ''
        );
    }, []);

    // Initialize date synchronously from state / global vars / Classic Editor DOM
    const [scheduleDate, setScheduleDate] = useState(() => {
        const fromState = normalizeDateString(state?.scheduleDate);
        if (fromState) return fromState;

        const globalDate =
            window?.WPSchedulePostsFree?.current_post_date ||
            window?.WPSchedulePosts?.current_post_date || '';
        if (globalDate) return normalizeDateString(globalDate);

        return getClassicEditorDate();
    });

    const [isOpenScheduleDate, setIsOpenScheduleDate] = useState(false);
    const anchorRef       = useRef();
    const isCleared       = useRef(false);
    const editorHydrated  = useRef(false);
    const userInteracted  = useRef(false);

    // Hydrate from Gutenberg once it finishes loading (async)
    useEffect(() => {
        if (editorHydrated.current || isCleared.current || scheduleDate || !editorPostDate) return;
        editorHydrated.current = true;
        setScheduleDate(editorPostDate);
    }, [editorPostDate, scheduleDate]);

    // Current post ID — Gutenberg first, then localized globals (Classic/Elementor/builders)
    const postId = useSelect((select) => {
        try {
            const editor = select('core/editor');
            if (editor?.getCurrentPostType?.()) {
                return editor.getCurrentPostId();
            }
        } catch (e) {}
        return (
            window?.WPSchedulePostsFree?.current_post_id ||
            window?.WPSchedulePosts?.current_post_id ||
            null
        );
    }, []);

    // Whether this post is carrying the prevent_future_post intent. It is not
    // in the editor store, so it has to come from the panel endpoint; without
    // it the state is active with nothing on screen saying so.
    const [preventFuturePost, setPreventFuturePost] = useState(false);
    const [panelStateLoaded, setPanelStateLoaded] = useState(false);

    // Status reported by our own endpoints. Clearing the intent moves the post
    // from 'publish' back to 'future' server-side, and neither the editor store
    // nor the localized globals hear about a raw apiFetch() mutation, so without
    // this the panel keeps rendering the pre-clear status until a reload.
    const [serverPostStatus, setServerPostStatus] = useState(null);
    const [statusSyncError, setStatusSyncError] = useState('');

    // What the editor said when the server last told us a status. The panel
    // endpoint is read once, on mount, so anything the author does afterwards —
    // publishing, reverting to draft — only shows up in the editor store. Once
    // that store moves off this baseline it is the newer of the two and wins;
    // without it the panel went on rendering the status the post had when it
    // opened.
    const serverStatusBaseline = useRef(null);
    const latestEditorStatus   = useRef(postStatus);
    latestEditorStatus.current = postStatus;

    const applyPanelState = (res) => {
        setPreventFuturePost(!!res?.data?.prevent_future_post);
        if (res?.data?.post_status) {
            serverStatusBaseline.current = latestEditorStatus.current;
            setServerPostStatus(res.data.post_status);
        }
    };

    useEffect(() => {
        if (!postId) return;
        let cancelled = false;
        getPostPanelSettings(postId).then((res) => {
            if (cancelled) return;
            applyPanelState(res);
        }).catch(() => {}).finally(() => {
            if (!cancelled) setPanelStateLoaded(true);
        });
        return () => { cancelled = true; };
    }, [postId]);

    // Save Changes scheduled or published the post (Footer); show that status here too.
    useEffect(() => {
        const onSynced = (event) => {
            const nextStatus = event?.detail?.post_status;
            if (!nextStatus) return;
            serverStatusBaseline.current = latestEditorStatus.current;
            setServerPostStatus(nextStatus);
        };
        window.addEventListener('wpsp-post-status-synced', onSynced);
        return () => window.removeEventListener('wpsp-post-status-synced', onSynced);
    }, []);

    // Publishing immediately changes the post behind the editor's back, so read it again.
    const handlePublished = () => getPostPanelSettings(postId).then((res) => {
        applyPanelState(res);
        dispatch({ type: 'SET_PUBLISH_IMMEDIATELY', payload: false });
        if (res?.data?.post_status) {
            syncCurrentPostStatus(res.data.post_status);
        }
        setStatusSyncError('');
    }).catch((error) => {
        const message = __('The post was published, but this editor could not refresh its state. Reload this editor before continuing.', 'wp-scheduled-posts');
        setStatusSyncError(message);
        console.error(message, error);
    });

    const editorMovedOn = serverStatusBaseline.current !== null
        && postStatus !== ''
        && postStatus !== serverStatusBaseline.current;
    const effectivePostStatus = editorMovedOn
        ? postStatus
        : (serverPostStatus || postStatus);
    const isScheduled = effectivePostStatus == 'future' ? true : false;
    const isPublished = effectivePostStatus == 'publish' ? true : false;

    const handleIntentCleared = (res) => {
        const nextStatus = res?.data?.post_status;
        if (!nextStatus) {
            const message = __('The schedule was restored, but the server did not return the current post status. Reload this editor before continuing.', 'wp-scheduled-posts');
            setStatusSyncError(message);
            console.error(message, res);
            return;
        }

        setServerPostStatus(nextStatus);
        try {
            syncCurrentPostStatus(nextStatus);
            // The editor now agrees, so this is the status to measure the next
            // editor change against.
            serverStatusBaseline.current = nextStatus;
            setStatusSyncError('');
            setPreventFuturePost(false);
        } catch (error) {
            const message = __('The schedule was restored, but this editor could not refresh its post status. Reload this editor before continuing.', 'wp-scheduled-posts');
            setStatusSyncError(message);
            console.error(message, error);
        }
    };

    const publishImmediatelyBtn = window.WPSchedulePostsFree?.publishImmediately || window.WPSchedulePosts?.publishImmediately || 'Current Date';
    const publishFutureDateBtn = window.WPSchedulePostsFree?.publishFutureDate || window.WPSchedulePosts?.publishFutureDate || 'Future Date';


    // Keep app context in sync so Footer "Save Changes" picks it up.
    // `isScheduled` reflects user intent to schedule:
    //   - On first render: true only if the post is already scheduled (status === 'future').
    //   - After user picks/clears a date: follows the picker (`!!scheduleDate`).
    // This prevents auto-hydrated post dates (drafts have a default post_date) from
    // incorrectly flipping `isScheduled` to true.
    useEffect(() => {
        dispatch({
            type: 'SET_SCHEDULE_DATE',
            payload: { value: scheduleDate || '', source: 'publish' },
        });
        const nextIsScheduled = userInteracted.current
            ? !!scheduleDate
            : effectivePostStatus === 'future';
        dispatch({ type: 'SET_IS_SCHEDULED', payload: nextIsScheduled });
        // A scheduled post keeps its date until Publish On changes (85063).
        dispatch({
            type: 'SET_SCHEDULE_DATE_LOCKED',
            payload: !userInteracted.current && effectivePostStatus === 'future',
        });
    }, [scheduleDate, effectivePostStatus, dispatch]);

    // ─── Render ───────────────────────────────────────────────────────────
    return (
        <div className="wpsp-post-panel-modal-settings-schedule">
            <div className="wpsp-post--card wpsp-post--card-publish-on">
                <div className="card--title">
                    <h4 className="title">{__('Default Schedule', 'wp-scheduled-posts')}</h4>
                </div>

                <div className="wpsp-post-items--wrapper">
                    <div className="wpsp-post--items">

                        {/* Label + tooltip */}
                        <div className="card--title">
                            <div className="schedule-on-label">
                                <h5 className="title">{__('Publish On', 'wp-scheduled-posts')}</h5>
                                <div className="schedule-on-tooltip">
                                    <span>
                                        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <circle cx="6.99935" cy="6.99935" r="5.83333" stroke="#667085" strokeWidth="1.2" />
                                            <path d="M7 4.08398V7.58398" stroke="#667085" strokeWidth="1.2" strokeLinecap="round" />
                                            <circle cx="6.99935" cy="9.33333" r="0.583333" fill="#667085" />
                                        </svg>
                                    </span>
                                    <div className="info">
                                        <span>{__('Set the date and time to publish or schedule this post.', 'wp-scheduled-posts')}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Date picker input */}
                        <div className="wpsp-date--picker" style={{ position: 'relative' }}>
                            <span ref={anchorRef}>
                                <input
                                    onClick={() => setIsOpenScheduleDate(true)}
                                    type="text"
                                    value={scheduleDate ? formatDateTime(scheduleDate) : ''}
                                    placeholder={__('Select date & time', 'wp-scheduled-posts')}
                                    readOnly
                                />
                            </span>

                            {/* Clear button */}
                            {scheduleDate && (
                                <span
                                    className="wpsp-date-clear-btn"
                                    onClick={() => {
                                        isCleared.current = true;
                                        userInteracted.current = true;
                                        setScheduleDate('');
                                    }}
                                    title={__('Clear date', 'wp-scheduled-posts')}
                                    style={{ position: 'absolute', right: '10px', top: '50%', transform: 'translateY(-50%)', cursor: 'pointer', display: 'flex', alignItems: 'center' }}
                                >
                                    <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M10.5 3.5L3.5 10.5M3.5 3.5L10.5 10.5" stroke="#667085" strokeWidth="1.2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </span>
                            )}

                            {/* DateTimePicker popover */}
                            {isOpenScheduleDate && (
                                <Popover
                                    anchor={anchorRef.current}
                                    placement="bottom-start"
                                    onClose={() => setIsOpenScheduleDate(false)}
                                >
                                    <div style={{ marginTop: '10px', textAlign: 'right' }}>
                                        <Button
                                            variant="secondary"
                                            isSmall
                                            onClick={() => {
                                                isCleared.current = false;
                                                userInteracted.current = true;
                                                setScheduleDate(siteNow());
                                            }}
                                        >
                                            {__('Now', 'wp-scheduled-posts')}
                                        </Button>
                                    </div>
                                    <DateTimePicker
                                        currentDate={scheduleDate || siteNow()}
                                        onChange={(date) => {
                                            isCleared.current = false;
                                            userInteracted.current = true;
                                            setScheduleDate(date);
                                        }}
                                        is12Hour={true}
                                    />
                                </Popover>
                            )}
                        </div>

                    </div>

                    { panelStateLoaded && isScheduled && !isPublished && !preventFuturePost && (
                        <PublishImmediately 
                            state={state}
                            dispatch={dispatch}
                            postId={postId}
                            publishImmediatelyBtn={publishImmediatelyBtn}
                            publishFutureDateBtn={publishFutureDateBtn}
                            onPublished={handlePublished}
                        />
                    )}

                    { panelStateLoaded && preventFuturePost && (
                        <PublishImmediatelyActive
                            postId={postId}
                            onCleared={handleIntentCleared}
                        />
                    )}

                    { panelStateLoaded && statusSyncError && (
                        <p className="sc-publish-future-notice" role="alert">
                            { statusSyncError }
                        </p>
                    ) }
                </div>
            </div>
        </div>
    );
};

export default ScheduleOn;
