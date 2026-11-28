import { __ } from '@wordpress/i18n';
import React from 'react';
import Modal from 'react-modal';
import { CloseIcon } from '../../../Shell/icons';
import './social.css';

// Rendered inside .wpsp-dash so the modal gets the page's colours; it opens above the profiles drawer.
const dashRoot = () => document.querySelector('.wpsp-dash') || document.body;

/** react-modal with the Social Profile look. The child renders the head, body and footer. */
const DashModal = ({ isOpen, onRequestClose, size = 'md', children }) => (
    <Modal
        isOpen={isOpen}
        // Escape that closed an open select menu (react-select prevents it) leaves the modal open.
        onRequestClose={(e) => !e?.defaultPrevented && onRequestClose && onRequestClose(e)}
        ariaHideApp={false}
        shouldCloseOnOverlayClick={false}
        parentSelector={dashRoot}
        overlayClassName="wpsp-cm-overlay"
        className={`wpsp-cm is-${size}`}
        aria={{ labelledby: 'wpsp-cm-title' }}
    >
        {children}
    </Modal>
);

/** Title bar with the close button. */
export const ModalHead = ({ title, onClose, closeRef = undefined }) => (
    <div className="wpsp-cm-head">
        <h3 id="wpsp-cm-title">{title}</h3>
        <button ref={closeRef} type="button" className="wpsp-cm-close" onClick={onClose} aria-label={__('Close', 'wp-scheduled-posts')}>
            <CloseIcon />
        </button>
    </div>
);

/** Network logo, a heading and one line of help at the top of the body. */
export const ModalHero = ({ logo, title, text = '' }) => (
    <div className="wpsp-cm-hero">
        <span className="wpsp-cm-logo">{logo && <img src={logo} alt="" />}</span>
        <h2>{title}</h2>
        {text && <p>{text}</p>}
    </div>
);

export default DashModal;
