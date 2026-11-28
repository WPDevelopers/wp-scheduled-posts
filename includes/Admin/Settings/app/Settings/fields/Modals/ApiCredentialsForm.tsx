import { __, sprintf } from "@wordpress/i18n";
import React, { useEffect, useRef, useState } from "react";
import { CopyToClipboard } from "react-copy-to-clipboard";
import { ArrowRightIcon, CheckCircleIcon, CheckIcon, CloseIcon, CopyIcon, KeyIcon } from "../../../Shell/icons";
import Toggle from "../Social/Toggle";

// Networks that always connect with the user's own app keys.
const FORM_ALWAYS = ["instagram", "facebook", "twitter", "threads"];

const ApiCredentialsForm = ({ props, platform, requestHandler, appInfo = [], onClose = null }) => {
  const [appID, SetAppID] = useState( appInfo['app_id'] ? appInfo['app_id'] : "" );
  const [appSecret, SetAppSecret] = useState(appInfo['app_secret'] ? appInfo['app_secret'] : "" );
  const [configID, SetConfigID] = useState(appInfo['config_id'] ? appInfo['config_id'] : "" );
  const [isManual, setIsManual] = useState(false);
  const [isMultiAccountError,setMultiAccountError] = useState(false);
  const [multiAccountErrorMessage,setMultiAccountErrorMessage] = useState();
  const [copied, setCopied] = useState(false);
  const [openIDConnect, setOpenIDConnect] = useState(false);
  const [busy, setBusy] = useState(false);
  const mounted = useRef(true);
  useEffect(() => () => { mounted.current = false; }, []);
  // The button that had focus is gone when the error shows; keep focus in the modal so Escape still works.
  const closeBtn = useRef(null);
  useEffect(() => { isMultiAccountError && closeBtn.current?.focus(); }, [isMultiAccountError]);

  const redirectURIv2 = "https://devapi.schedulepress.com/v2/callback.php";
  const [redirectURI, SetRedirectURI] = useState(
      "https://api.schedulepress.com/callback.php"
  );

  // The three built-ins SchedulePress runs a shared app for, plus any platform
  // an extension registered that says it has one.
  const hasAutomatic =
    platform == "linkedin" ||
    platform == "pinterest" ||
    Boolean(props?.automatic_connect);

  const label = props?.label || platform;
  const currentActiveAccountType = localStorage.getItem('account_type');
  // Facebook Groups can no longer be posted to.
  const isGroup = platform == 'facebook' && currentActiveAccountType == 'group';

  // Which form fields this network asks for; null when it has none (shared app only).
  const fields = ['medium', 'bluesky', 'mastodon'].includes(platform)
    ? platform
    : (isManual || FORM_ALWAYS.includes(platform)) ? 'app' : null;
  const oauth = hasAutomatic && !isManual;

  const handleResult = (res) => {
    if( res?.error ) {
      setMultiAccountError(true);
      setMultiAccountErrorMessage(res?.message);
    }
    return res;
  };

  // One request at a time; a second click while it runs does nothing.
  const run = (send) => {
    if (busy) {
      return;
    }
    setBusy(true);
    return Promise.resolve(send()).then(handleResult).finally(() => mounted.current && setBusy(false));
  };

  const handleProfileConnection = () => {
    run(() => requestHandler(redirectURIv2, '', '', platform));
  }
  const onSubmitHandler = (event) => {
    event.preventDefault();
    if (redirectURI && appID && appSecret || ( appID && platform == 'medium' ) || ( appID && appSecret && platform == 'bluesky' ) || ( appID && appSecret && platform == 'mastodon' )) {
      run(() => requestHandler(redirectURI, appID, appSecret,platform, openIDConnect, { configId: platform == 'instagram' ? configID.trim() : '' }));
    }
  }
  const handleURICopy = () => {
    setCopied(true);
    setTimeout(() => {
      setCopied(false);
    }, 2000);
  };

  const close = () => onClose && onClose();

  const field = (id, text, input, hint = null) => (
    <div className="wpsp-cm-field">
      <label className="wpsp-cm-label" htmlFor={id}>{text}</label>
      {input}
      {hint && <div className="wpsp-cm-hint">{hint}</div>}
    </div>
  );

  const textInput = (id, value, setValue, placeholder, type = "text", required = true, disabled = false) => (
    <input
      id={id}
      className="wpsp-cm-input"
      type={type}
      required={required}
      disabled={disabled}
      value={value}
      placeholder={placeholder}
      autoComplete="off"
      onChange={(e) => setValue(e.target.value)}
    />
  );

  // Read-only Redirect URI the user copies into their app's callback field.
  const redirectField = () => field(
    `wpsp-cm-redirect-${platform}`,
    __('Redirect URI', 'wp-scheduled-posts'),
    <div className="wpsp-cm-readonly">
      <input id={`wpsp-cm-redirect-${platform}`} type="text" value={redirectURI} readOnly onChange={(e) => SetRedirectURI(e.target.value)} />
      <CopyToClipboard text={redirectURI} onCopy={() => handleURICopy()}>
        <button
          type="button"
          className={`wpsp-cm-copy${copied ? ' is-copied' : ''}`}
          aria-label={copied ? __('Copied', 'wp-scheduled-posts') : __('Copy Redirect URI', 'wp-scheduled-posts')}
          title={copied ? __('Copied', 'wp-scheduled-posts') : __('Copy', 'wp-scheduled-posts')}
        >
          {copied ? <CheckIcon /> : <CopyIcon />}
        </button>
      </CopyToClipboard>
    </div>,
    props?.modal?.redirect_url_desc
  );

  const appFields = () => (
    <>
      {redirectField()}
      { platform == 'linkedin' &&
        <div className="wpsp-cm-switch">
          <label htmlFor="linkedin_openid_status">{ __( 'OpenID Connect','wp-scheduled-posts' ) }</label>
          <Toggle id="linkedin_openid_status" checked={openIDConnect} onChange={(e) => setOpenIDConnect(e.target.checked)} label={__('OpenID Connect', 'wp-scheduled-posts')} />
        </div>
      }
      {field(`wpsp-cm-app-id-${platform}`, __('App ID', 'wp-scheduled-posts'),
        textInput(`wpsp-cm-app-id-${platform}`, appID, SetAppID, platform === "twitter" ? __("API ID", "wp-scheduled-posts") : __("App ID", "wp-scheduled-posts"), "text", true, isGroup))}
      {field(`wpsp-cm-app-secret-${platform}`, __('App Secret', 'wp-scheduled-posts'),
        textInput(`wpsp-cm-app-secret-${platform}`, appSecret, SetAppSecret, platform === "twitter" ? __("API Secret Key", "wp-scheduled-posts") : __("App Secret", "wp-scheduled-posts"), "text", true, isGroup))}
      { platform == 'instagram' &&
        field('wpsp-cm-config-id', __('Configuration ID', 'wp-scheduled-posts'),
          textInput('wpsp-cm-config-id', configID, SetConfigID, __("Configuration ID", "wp-scheduled-posts"), "text", false),
          __( 'From your Meta app: Use cases › Manage messaging & content on Instagram › API setup with Unified login › Configure your app. Leave it empty only for an app that still uses Instagram Login.','wp-scheduled-posts' ))
      }
      { isGroup &&
        <div className="wpsp-cm-warning" dangerouslySetInnerHTML={ { __html: '<a target="_blank" href="https://developers.facebook.com/docs/graph-api/changelog/version19.0">Meta shut down its Facebook Groups API as of April 22, 2024</a>, and SchedulePress will no longer be able to post to Facebook Groups on your behalf.' } }></div>
      }
    </>
  );

  const formFields = {
    app: appFields,
    medium: () => field('wpsp-cm-medium-token', __('Access Token', 'wp-scheduled-posts'),
      textInput('wpsp-cm-medium-token', appID, SetAppID, __("Access Token", "wp-scheduled-posts"))),
    bluesky: () => (
      <>
        {field('wpsp-cm-bluesky-handle', __('Identifier / Handle', 'wp-scheduled-posts'),
          textInput('wpsp-cm-bluesky-handle', appID, SetAppID, __("name.bsky.social", "wp-scheduled-posts")))}
        {field('wpsp-cm-bluesky-password', __('App Password', 'wp-scheduled-posts'),
          textInput('wpsp-cm-bluesky-password', appSecret, SetAppSecret, __("xxxx-xxxx-xxxx-xxxx", "wp-scheduled-posts"), "password"))}
      </>
    ),
    mastodon: () => (
      <>
        {redirectField()}
        {field('wpsp-cm-mastodon-url', __('Instance URL', 'wp-scheduled-posts'),
          textInput('wpsp-cm-mastodon-url', appID, SetAppID, __("https://mastodon.social/@username", "wp-scheduled-posts")))}
        {field('wpsp-cm-mastodon-token', __('Access Token', 'wp-scheduled-posts'),
          textInput('wpsp-cm-mastodon-token', appSecret, SetAppSecret, __("Your Mastodon access token", "wp-scheduled-posts"), "password"))}
      </>
    ),
  };

  const heroText = oauth
    /* translators: %s: social network name */
    ? sprintf(__("You'll sign in on %s and come back here to pick your profiles.", 'wp-scheduled-posts'), label)
    : ({
        medium: __('Paste the integration token from your Medium settings.', 'wp-scheduled-posts'),
        bluesky: __('Use your handle and an App Password.', 'wp-scheduled-posts'),
        mastodon: __('Use your instance URL and an access token.', 'wp-scheduled-posts'),
      }[platform] || sprintf(
        /* translators: %s: social network name */
        __('Enter the keys from your own %s app.', 'wp-scheduled-posts'), label));

  // What the shared app is allowed to do, shown before the user leaves for the network.
  const scopes = [
    __('Read your basic profile information', 'wp-scheduled-posts'),
    __('Post on your behalf when your posts are shared', 'wp-scheduled-posts'),
    {
      pinterest: __('Read your boards so you can pick where to pin', 'wp-scheduled-posts'),
      linkedin: currentActiveAccountType == 'page' ? __('Post to the Pages you manage', 'wp-scheduled-posts') : '',
    }[platform] || '',
  ].filter(Boolean);

  const formId = `wpsp-cm-form-${platform}`;
  const primaryLabel = oauth
    /* translators: %s: social network name */
    ? sprintf(__('Continue to %s', 'wp-scheduled-posts'), label)
    : __('Connect account', 'wp-scheduled-posts');

  return (
    <>
      <div className="wpsp-cm-head">
        <h3 id="wpsp-cm-title">{ __('Connect profile', 'wp-scheduled-posts') }</h3>
        <button ref={closeBtn} type="button" className="wpsp-cm-close" onClick={close} aria-label={__('Close', 'wp-scheduled-posts')}><CloseIcon /></button>
      </div>
      <div className={`wpsp-cm-body ${platform ? platform + '_wrapper' : ""}`}>
        { !isMultiAccountError ? (
          <>
            <div className="wpsp-cm-hero">
              <span className="wpsp-cm-logo"><img src={`${props?.modal?.logo}`} alt="" /></span>
              <h2>{
                /* translators: %s: social network name */
                sprintf(__('Connect %s', 'wp-scheduled-posts'), label)
              }</h2>
              <p>{heroText}</p>
            </div>
            {hasAutomatic && (
              <div className="wpsp-cm-tabs" role="tablist" aria-label={__('Connection method', 'wp-scheduled-posts')}>
                <button type="button" role="tab" aria-selected={!isManual} className={!isManual ? 'is-active' : ''} onClick={() => setIsManual(false)}>
                  <CheckCircleIcon />{ __('Connect Your Account', 'wp-scheduled-posts') }
                </button>
                <button type="button" role="tab" aria-selected={isManual} className={isManual ? 'is-active' : ''} onClick={() => setIsManual(true)}>
                  <KeyIcon />{ __('App Credentials', 'wp-scheduled-posts') }
                </button>
              </div>
            )}
            {oauth && (
              <div className="wpsp-cm-scopes">
                <div className="wpsp-cm-scopes-h">{ __('SchedulePress will be able to', 'wp-scheduled-posts') }</div>
                <ul>
                  {scopes.map((text) => <li key={text}><CheckIcon /><span>{text}</span></li>)}
                </ul>
              </div>
            )}
            {fields && (
              <form id={formId} className="wpsp-cm-form" onSubmit={onSubmitHandler}>
                {formFields[fields]()}
              </form>
            )}
            {fields && props?.modal?.desc && (
              <div className="wpsp-cm-help" dangerouslySetInnerHTML={{ __html: props.modal.desc }}></div>
            )}
          </>
        ) : (
          <div className="wpsp-cm-error" role="alert">
              <p dangerouslySetInnerHTML={ { __html: multiAccountErrorMessage } }></p>
          </div>
        ) }
      </div>
      <div className="wpsp-cm-foot">
        <button type="button" className="wpsp-sp-btn" onClick={close}>
          { isMultiAccountError ? __('Close', 'wp-scheduled-posts') : __('Cancel', 'wp-scheduled-posts') }
        </button>
        { !isMultiAccountError && (oauth || fields) && (
          <button
            type={oauth ? 'button' : 'submit'}
            form={oauth ? undefined : formId}
            className="wpsp-sp-btn is-primary"
            onClick={oauth ? handleProfileConnection : undefined}
            disabled={isGroup}
            aria-disabled={busy || undefined}
            aria-busy={busy || undefined}
          >
            {busy ? __('Connecting…', 'wp-scheduled-posts') : primaryLabel}
            {!busy && <ArrowRightIcon />}
          </button>
        )}
      </div>
    </>
  );
};
export default ApiCredentialsForm;
