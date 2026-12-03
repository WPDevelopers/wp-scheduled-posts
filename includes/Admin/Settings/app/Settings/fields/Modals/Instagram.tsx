import React, { useState } from 'react'
import { __ } from '@wordpress/i18n'
import { handleImageError } from '../../helper/helper';
import { toggleRowCheckbox } from './toggleRowCheckbox';

export default function Instagram({ platform, data, addProfileToggle, savedProfile }) {
    let error_message = '';
    if( data.length <= 0 ) {
        error_message = __('It seems that there are no Instagram accounts associated to your Facebook profile.', 'wp-scheduled-posts');
    }
    return (
        <>
           <div className='wpsp-modal-social-platform'>
                { data.length > 0 && 
                    <ul>
                        {data.map((item, index) => (
                            <li key={index}>
                                <div className='item-content' onClick={toggleRowCheckbox}>
                                    <div className='entry-thumbnail'>
                                        <img 
                                            src={`${item?.thumbnail_url}`} 
                                            alt={__(item?.name, 'wp-scheduled-posts')}
                                            onError={handleImageError} // Attach the error handler
                                        />
                                        <h4 className='entry-title'>
                                            {item.name}
                                        </h4>
                                    </div>
                                    <div className='control'>
                                        <input
                                            type='checkbox'
                                            aria-label={item?.name}
                                            onChange={(e) => {
                                                addProfileToggle(
                                                    item,
                                                    index,
                                                    e
                                                )
                                            }}
                                        />
                                        <div></div>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                }
                { data.length <= 0 &&
                    <span className='profile-not-found-message'>{ error_message }</span>
                }
                <button
                type="submit"
                className="wpsp-modal-save-account"
                onClick={(event) => {
                  event.preventDefault();
                  savedProfile(event, platform)
                }}
                >{ __( 'Save','wp-scheduled-posts' ) }</button>
            </div>
        </>
    )
}
