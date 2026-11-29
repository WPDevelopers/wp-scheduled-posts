import React from 'react';
import Settings from '../Content/Settings';
import SocialShare from '../Content/SocialShare';
const Content = () => {
    return (
        <div className="wpsp-post-panel-modal-content-wrap">
            <div className="wpsp-post-panel-modal-content">
                <div className="wpsp-panel-main">
                    <Settings />
                    <SocialShare />
                </div>
                {/* The Social Share editor renders the post preview here. */}
                <aside className="wpsp-panel-preview" id="wpsp-panel-preview" aria-label={wp.i18n.__('Post preview', 'wp-scheduled-posts')}>
                    <h3 className="wpsp-panel-preview-title">{wp.i18n.__('Post preview', 'wp-scheduled-posts')}</h3>
                </aside>
            </div>
        </div>
    );
};

export default Content;
