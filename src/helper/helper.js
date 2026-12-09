
export const fetchSocialProfileData = async (url,queryParams, customQuery = true) => {
    let queryString;
    if( customQuery ) {
        queryString = Object.keys(queryParams)
        .map(key => `${key}=${encodeURIComponent(queryParams[key])}`)
        .join('&');
    }else{
        queryString = queryParams;
    }
    
      return await wp.apiFetch({
        path: `${url}?${queryString}`,
      })
      .then((data) => {
        return data;
      })
      .catch((error) => {
        return error;
      });
};
export const fetchPinterestSection = async (body) => {
  return await wp.apiFetch( {
      path: 'wp-scheduled-posts/v1/fetch_pinterest_section',
      method: 'POST',
      data: body,
  } ).then( ( res ) => {
      return res;
  } );
};


/**
 * Update Pro Settings
 * 
 * @param {number} postId 
 * @param {object} data 
 * @returns {Promise}
 */
export const updateProSettings = ( postId, data ) => {
    return wp.apiFetch({
        path: `/wp-scheduled-posts/v1/update-settings/${postId}`,
        method: 'POST',
        data: {
            ...data,
            post_id: postId,
        }
    });
};

/**
 * Read the saved panel state for a post.
 *
 * Includes `prevent_future_post`, which nothing else exposes: it is written
 * when a future-dated post is published early and keeps forcing 'publish' on
 * every later save until it is cleared.
 *
 * @param {number} postId
 * @returns {Promise}
 */
export const getPostPanelSettings = ( postId ) => {
    return wp.apiFetch({
        path: `/wp-scheduled-posts/v1/post-panel/${postId}`,
        method: 'GET',
    });
};

/**
 * Turn "publish future post immediately" back off and, when the date has not
 * passed yet, return the post to its schedule.
 *
 * @param {number} postId
 * @returns {Promise}
 */
export const clearPublishImmediately = ( postId ) => {
    return wp.apiFetch({
        path: `/wp-scheduled-posts/v1/update-settings/${postId}`,
        method: 'DELETE',
    });
};
// Profiles a new post starts with: the first enabled one per network, never a LinkedIn Page; Pro picks more.
export const defaultSocialProfiles = ( platform, enabled ) => {
    const first = enabled.filter( ( profile ) => ! ( platform === 'linkedin' && profile?.type === 'organization' ) ).slice( 0, 1 );
    const picked = wp.hooks.applyFilters( 'wpsp_social_default_profiles', first, { platform, enabled } );
    return Array.isArray( picked ) ? picked : first;
};
