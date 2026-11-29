import React, { useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import './ai.css';

const EyeIcon = (
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
    <circle cx="12" cy="12" r="3" />
  </svg>
);

const EyeOffIcon = (
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
    <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
    <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
    <line x1="2" y1="2" x2="22" y2="22" />
  </svg>
);

/**
 * OpenAI API key on Write With AI: key input, a test against OpenAI, remove with undo.
 * Saved value and name are unchanged (`openai_api_key`); the Settings app saves each change.
 */
const OpenAI = (props) => {
  const { name = 'openai_api_key', id, label, help, value, onChange } = props;
  const [show, setShow] = useState(false);
  const [keyValue, setKeyValue] = useState(value || '');
  const [testing, setTesting] = useState(false);
  const [result, setResult] = useState<null | { success: boolean; message: string }>(null);
  const [removed, setRemoved] = useState('');
  const input = useRef<HTMLInputElement>(null);
  const undoBtn = useRef<HTMLButtonElement>(null);
  // Remove disables itself, so focus goes to Undo (and back to the input after Undo).
  const focusLater = (ref) => window.requestAnimationFrame(() => ref.current?.focus());

  const save = (val) => {
    setKeyValue(val);
    setResult(null);
    onChange({ target: { type: 'text', name, value: val } });
  };

  const remove = () => {
    setRemoved(keyValue);
    setShow(false);
    save('');
    focusLater(undoBtn);
  };

  const undo = () => {
    save(removed);
    setRemoved('');
    focusLater(input);
  };

  const test = () => {
    if (testing) {
      return;
    }
    setTesting(true);
    setResult(null);
    apiFetch({ path: 'wp-scheduled-posts/v1/ai-test-key', method: 'POST', data: { api_key: keyValue } })
      .then((res: any) => setResult({
        success: !!res?.success,
        message: res?.message || (res?.success ? __('Connection successful.', 'wp-scheduled-posts') : __('Connection failed.', 'wp-scheduled-posts')),
      }))
      .catch((err: any) => setResult({ success: false, message: err?.message || __('Connection failed. Please try again.', 'wp-scheduled-posts') }))
      .finally(() => setTesting(false));
  };

  const hasKey = keyValue.trim().length > 0;
  let status = { cls: 'is-empty', text: __('Not added', 'wp-scheduled-posts') };
  if (testing) {
    status = { cls: 'is-busy', text: __('Testing…', 'wp-scheduled-posts') };
  } else if (result) {
    status = result.success ? { cls: 'is-ok', text: __('Connected', 'wp-scheduled-posts') } : { cls: 'is-error', text: __('Not working', 'wp-scheduled-posts') };
  } else if (hasKey) {
    status = { cls: 'is-added', text: __('Added, not tested', 'wp-scheduled-posts') };
  }

  return (
    <div className="wpsp-ai-key">
      <div className="wpsp-ai-key-head">
        <label htmlFor={id}>{label}</label>
        <span className={'wpsp-ai-status ' + status.cls}>{status.text}</span>
      </div>
      <p className="wpsp-ai-help" id={id + '-help'}>
        {help}{' '}
        <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">
          {__('Get a key', 'wp-scheduled-posts')}
          <span className="screen-reader-text"> {__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
          <span aria-hidden="true"> ↗</span>
        </a>
      </p>
      <div className="wpsp-ai-row">
        <div className="wpsp-ai-input">
          <input
            ref={input}
            id={id}
            type={show ? 'text' : 'password'}
            value={keyValue}
            placeholder="sk-..."
            onChange={(e) => { save(e.target.value); setRemoved(''); }}
            aria-describedby={id + '-help'}
            autoComplete="off"
            spellCheck={false}
          />
          <button
            type="button"
            className="wpsp-ai-eye"
            onClick={() => setShow((s) => !s)}
            disabled={!hasKey}
            aria-label={show ? __('Hide API key', 'wp-scheduled-posts') : __('Show API key', 'wp-scheduled-posts')}
            aria-pressed={show}
          >
            {show ? EyeOffIcon : EyeIcon}
          </button>
        </div>
        <button type="button" className="wpsp-ai-btn is-primary" onClick={test} disabled={testing || !hasKey}>
          {testing ? __('Testing…', 'wp-scheduled-posts') : __('Test connection', 'wp-scheduled-posts')}
        </button>
        <button type="button" className="wpsp-ai-btn is-danger" onClick={remove} disabled={testing || !hasKey}>
          {__('Remove key', 'wp-scheduled-posts')}
        </button>
      </div>
      <div className="wpsp-ai-live" role="status">
        {result && <p className={'wpsp-ai-result ' + (result.success ? 'is-ok' : 'is-error')}>{result.message}</p>}
        {removed && !hasKey && (
          <p className="wpsp-ai-result">
            {__('Key removed. Write With AI is off until a key is added.', 'wp-scheduled-posts')}{' '}
            <button type="button" ref={undoBtn} className="wpsp-ai-undo" onClick={undo}>{__('Undo', 'wp-scheduled-posts')}</button>
          </p>
        )}
      </div>
    </div>
  );
};

export default OpenAI;
