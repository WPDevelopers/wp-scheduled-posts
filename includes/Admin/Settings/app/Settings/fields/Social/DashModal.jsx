import React from 'react';
import Modal from 'react-modal';
import './social.css';

// Rendered inside .wpsp-dash so the modal gets the page's colours; it opens above the profiles drawer.
const dashRoot = () => document.querySelector('.wpsp-dash') || document.body;

/** react-modal with the Social Profile look. The child renders the head, body and footer. */
const DashModal = ({ isOpen, onRequestClose, size = 'md', children }) => (
    <Modal
        isOpen={isOpen}
        onRequestClose={onRequestClose}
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

export default DashModal;
