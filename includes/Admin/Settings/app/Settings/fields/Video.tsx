import classNames from 'classnames';
import React, { useState } from 'react'
import { __ } from '@wordpress/i18n';

// Embeds use YouTube's no-cookie host.
const embedUrl = (url = '') => {
  const src = url.replace(/^https:\/\/(www\.)?youtube\.com\/embed\//, 'https://www.youtube-nocookie.com/embed/');
  return src + (src.includes('?') ? '&' : '?') + 'autoplay=1';
};

const List = (props) => {
  // Nothing loads from YouTube until the admin clicks play.
  const [playing, setPlaying] = useState(false);

  return (
      <div className={classNames('wprf-control', 'wprf-video', `wprf-${props.name}-video`, props?.classes)}>
          <h4>{props?.label}</h4>
          {playing ? (
            <iframe width={props?.width} height={props?.height} src={embedUrl(props?.url)} allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen></iframe>
          ) : (
            <button type="button" className="wprf-video-play" style={{ width: '100%', maxWidth: props?.width, height: props?.height }} onClick={() => setPlaying(true)}>
              <span className="wprf-video-play-icon" aria-hidden="true"></span>
              <span className="wprf-video-play-text">{__('Play video', 'wp-scheduled-posts')}</span>
              <span className="wprf-video-play-note">{__('Loads from YouTube', 'wp-scheduled-posts')}</span>
            </button>
          )}
      </div>
  )
}

export default List;
