import { __ } from "@wordpress/i18n";
import React, { useEffect, useState } from 'react';
import DashModal, { ModalHead, ModalHero } from "../Social/DashModal";
import { completeReconnect, generateTabURL, getPinterestBoardSection, getProfileData, allowsMultipleProfiles } from "../../helper/helper";
import ProfileLimitNotice from "../utils/ProfileLimitNotice";
import Facebook from "./Facebook";
import Linkedin from "./Linkedin";
import Pinterest from "./Pinterest";
import Twitter from "./Twitter";
import Instagram from "./Instagram";
import PlatformProfileList from "./PlatformProfileList";

import {
    useBuilderContext,
} from "quickbuilder";
import Threads from "./Threads";
import apiFetch from "@wordpress/api-fetch";
import { SweetAlertToaster } from "../../ToasterMsg";

function SocialModal({setSelectedProfile,props, type, profileItem = '', isProfileEditModal = false, setProfileEditModal = null , profileStatus,selectedProfile = [] }) {
    const builderContext = useBuilderContext();

    const [requestSending, setRequestSending] = useState(false);
    const [profileDataModal, setProfileDataModal] = useState(false);
    const [error, setError] = useState("");
    const [fbPage, setFbPage] = useState([]);
    const [fbGroup, setFbGroup] = useState([]);
    // Any platform that returns a plain profile list, including ones an
    // extension registered.
    const [extensionProfiles, setExtensionProfiles] = useState([]);
    const [pinterestBoards, setPinterestBoards] = useState([]);
    const [instagramProfiles, setInstagramProfiles] = useState([]);
    const [threadsProfiles, setThreadsProfiles] = useState([]);
    const [responseData, setResponseData] = useState([]);
    const [linkedInData, setLinkedInData] = useState({})
    const [savedProfile,setSavedProfile] = useState(props?.value ?? []);
    const [cashedSectionData, setCashedSectionData] = useState({});
    const [singlePinterestBoard,setSinglePinterestBoard] = useState('');
    const [isErrorMessage, setIsErrorMessage] = useState(false)
    const [savedProfileId, setSavedProfileId] = useState([]);

    let account_type = localStorage.getItem('account_type');

    useEffect(() => {
        // Send API request fo fetching data
        const getQueryParams = (query) => {
            // This window is a reconnect popup that has already handed its
            // callback to the settings screen that opened it. The code in there
            // can only be exchanged once, and that screen is exchanging it.
            // @ts-ignore
            if (window.__wpspOAuthPopupHandled) {
                return;
            }
            const params = new URLSearchParams(query);
            const error = params.get('error_message');
            const isCallback = params.get('action') === 'wpsp_social_add_social_profile' && params.get("type") == type;
            if( error ) {
                // Show a failed connect like a successful one: this platform's window on Social Profile (#149).
                if( isCallback ) {
                    setError(error);
                    setProfileDataModal(true);
                    if (history.pushState) {
                        generateTabURL();
                        builderContext.setActiveTab('layout_social_profile');
                    }
                }
            }else{
                if( isCallback ) {
                    setProfileDataModal(true);
                    setRequestSending(true);
                    // remove unnecessary query string and active social profile tab
                    if (history.pushState) {
                        generateTabURL();
                        builderContext.setActiveTab('layout_social_profile');
                    }
                    getProfileData(params).then(response => {
                        setRequestSending(false);
                        // A refused account lookup comes back as a message; show it instead of a blank profile (65261).
                        if( response?.success === false ) {
                            setError(typeof response.data === 'string' && response.data ? response.data : __('Could not read the account. Please try again.', 'wp-scheduled-posts'));
                            return;
                        }
                        if( account_type == 'page' ) {
                            setFbPage(response.page);
                        }else if( account_type == 'group' ) {
                            setFbGroup(response.group);
                        }else{
                            setFbPage(response.page);
                            setFbGroup(response.group);
                        }
                        setInstagramProfiles(response.profiles)
                        setExtensionProfiles(response.profiles)
                        setResponseData([response.data]);
                        setThreadsProfiles(response.profiles);
                        setLinkedInData(response.linkedin);
                        setPinterestBoards(response.boards);
                    })
                }
            }
        };
        getQueryParams(window.location.search);
    },[window.location]);

    useEffect( () => {
        if( profileItem ) {
            // @ts-ignore
            setSinglePinterestBoard(profileItem);
            setProfileDataModal(true);
        }
    },[profileItem] )

    const closeProfileDataModal = () => {
        if( type == 'pinterest' ) {
            setProfileEditModal(false);
        }
        setProfileDataModal(false);
        // Otherwise the next time this window opens (e.g. editing a board) it shows the old error.
        setError("");
    };
    // Add linkedin profile
    const addProfileToggle = (item, index, e) => {
        if( e.target.checked ) {
            if (!allowsMultipleProfiles()) {
                // @ts-ignore
                if (!savedProfile || (savedProfile && savedProfile.length == 0)) {
                    setIsErrorMessage(false)
                    if (!savedProfile.some((profile) => profile.id === item.id)) {
                        item.status = profileStatus;
                        setSavedProfile((prevItems) => [...prevItems, item]);
                        setSavedProfileId((prevIds) => [...prevIds, item.id]); // Add ID to savedProfileId
                    }
                } else {
                    e.target.checked = false;
                    setIsErrorMessage(true)
                }
            } else {
                if ( savedProfile && !savedProfile.some((profile) => profile.id === item.id)) {
                    item.status = profileStatus;
                    // Update access token
                    if( type == 'linkedin' ) {
                        // The new authorisation also renews the matching profile. Copy its
                        // expiry with the token: the server keeps stored credentials unless
                        // the form's copy expires later.
                        const linkedinCredentials = (source) => Object.fromEntries(
                            ['access_token', 'refresh_token', 'expires_in', 'rt_expires_in']
                                .filter((field) => source?.[field] !== undefined && source?.[field] !== null && source?.[field] !== '')
                                .map((field) => [field, source[field]])
                        );
                        // Find the matching item in savedProfile and update its access_token
                        let updatedSavedProfile = savedProfile.map(savedItem => {
                            if( item.type == 'person' ) {
                                if (savedItem.profile_id === item.id) {
                                    return { ...savedItem, ...linkedinCredentials(item) };
                                }
                                return savedItem;
                            }else{
                                if (savedItem.id === item.profile_id) {
                                    return { ...savedItem, ...linkedinCredentials(item) };
                                }
                                return savedItem;
                            }

                        });
                        updatedSavedProfile.push(item);
                        setSavedProfile(updatedSavedProfile);
                        setSavedProfileId((prevIds) => [...prevIds, item.id]); // Add ID to savedProfileId
                        setIsErrorMessage(false)
                    }else{
                        setIsErrorMessage(false)
                        setSavedProfile((prevItems) => [...prevItems, item]);
                        setSavedProfileId((prevIds) => [...prevIds, item.id]); // Add ID to savedProfileId
                    }
                }
            }
        }else{
            setIsErrorMessage(false)
            setSavedProfile((prevItems) => prevItems.filter((prevItem) => prevItem.id !== item.id));
        }
    }

    const noSection = { label: __("No Section",'wp-scheduled-posts'), value: "" };

    const fetchSectionData = (defaultBoard, profile, updateOptions) => {
        let options = [noSection];
        if (!cashedSectionData?.[defaultBoard]) {
          if (defaultBoard) {
            getPinterestBoardSection(defaultBoard,profile).then( (response:any) => {
                if (response.success === true) {
                    const sections = response.data?.map((section) => {
                      return {
                        label: section.name,
                        value: section.id,
                      };
                    });
                    options = [...options, ...sections];
                    updateOptions(options);
                    setCashedSectionData({
                      ...cashedSectionData,
                      [defaultBoard]: options,
                    });
                } else {
                    updateOptions(options);
                }
            })
            .catch(function () {
                updateOptions(options);
            });
          }
        } else {
          updateOptions(cashedSectionData?.[defaultBoard]);
        }
    };

    const addPinterestProfileToggle = (item,defaultSection,event, board) => {
        const pinterestItem = { ...item, boards : pinterestBoards, defaultSection: defaultSection, default_board_name : board };
        if( event?.target?.checked ) {
            if (!allowsMultipleProfiles()) {
                // @ts-ignore
                if (!savedProfile || savedProfile === 'undefined' || (savedProfile && savedProfile.length == 0)) {
                    setIsErrorMessage(false)
                    pinterestItem.status = profileStatus;
                    setSavedProfile((prevItems) => [...prevItems, pinterestItem]);
                } else {
                    event.target.checked = false;
                    setIsErrorMessage(true)
                }
            } else {
                if ( savedProfile && !savedProfile.some((profile) => profile.default_board_name.value === pinterestItem.default_board_name.value)) {
                    pinterestItem.status = profileStatus;
                    setSavedProfile((prevItems) => [...prevItems, pinterestItem]);
                    setIsErrorMessage(false)
                }else{
                    pinterestItem.status = profileStatus;
                    setSavedProfile((prevItems) => [...prevItems, pinterestItem]);
                }
            }
        }else if( event === 'save-edit' ) {
            const pinterestEditedItem = selectedProfile.map(profile => {
                if (profile?.default_board_name?.label === pinterestItem?.default_board_name?.label) {
                  return pinterestItem;
                } else {
                  return profile;
                }
            });
            setSavedProfile( pinterestEditedItem );
            setSelectedProfile( pinterestEditedItem );
        }else{
            setIsErrorMessage(false)
            setSavedProfile((prevItems) => prevItems?.filter((prevItem) => prevItem.default_board_name.value !== pinterestItem.default_board_name.value));
        }
    }

    useEffect( () => {
        if( isProfileEditModal ) {
            setProfileDataModal(isProfileEditModal)
        }
    },[isProfileEditModal])

    /**
     * Stored profiles this fresh grant also covers: a new page's LinkedIn person, or the Pinterest account a board was added to.
     *
     * @return {{payload: object|null, targets: string[]}}
     */
    const renewalTargets = () => {
        const stored = Array.isArray(props?.value) ? props.value : [];
        const sameId = (a, b) => String(a) === String(b);
        // A grant from another app can't renew a profile saved with a different one.
        const sameApp = (profile, grant) => String(profile?.app_id ?? '') === String(grant?.app_id ?? '');
        if (type === 'linkedin') {
            const payload = linkedInData;
            const targets = savedProfile
                .filter((p) => p?.profile_id && !stored.some((s) => sameId(s?.id, p?.id)))
                .map((p) => stored.find((s) => sameId(s?.id, p.profile_id)))
                .filter((person) => person && sameApp(person, payload))
                .map((person) => String(person.id));
            return { payload, targets: Array.from(new Set(targets)) };
        }
        if (type === 'pinterest') {
            const payload = responseData?.[0];
            const id = payload?.id;
            const account = stored.filter((s) => sameId(s?.id, id));
            const added = savedProfile.filter((p) => sameId(p?.id, id)).length > account.length;
            const renew = id && account.length && added && account.every((s) => sameApp(s, payload));
            return { payload, targets: renew ? [String(id)] : [] };
        }
        return { payload: null, targets: [] };
    };

    /**
     * Have the server write the fresh grant onto those profiles, before the settings save that keeps stored credentials.
     *
     * @param {object}   payload The fetch step's response.
     * @param {string[]} targets Stored profile ids.
     * @return {Promise<object[]>} The list to save, with the renewed profiles updated.
     */
    const renewStoredProfiles = async (payload, targets) => {
        const renewed = [];
        // One at a time: each call rewrites the whole option.
        for (const id of targets) {
            const res = await completeReconnect(type, id, payload);
            if (res?.success) {
                renewed.push(id);
            }
        }
        const fresh = {};
        ['access_token', 'refresh_token', 'expires_in', 'rt_expires_in'].forEach((field) => {
            if (payload?.[field]) {
                fresh[field] = payload[field];
            }
        });
        return savedProfile.map((p) => renewed.includes(String(p?.id)) ? { ...p, ...fresh, renewal_failed: false } : p);
    };

    const addSavedProfile = (event, platform) => {
        const { payload, targets } = renewalTargets();
        // Stay synchronous without a fresh grant: the board edit's Save sets its list right after this call.
        if (targets.length) {
            renewStoredProfiles(payload, targets).then((list) => finishSave(list, platform));
        } else {
            finishSave(savedProfile, platform);
        }
    }

    const finishSave = (list, platform) => {
        setSelectedProfile(list);
        closeProfileDataModal();

         apiFetch( {
            path  : 'wp-scheduled-posts/v1/save-profile',
            method: 'POST',
            data  : { platform: platform, profiles : savedProfileId },
        } ).then( ( res ) => {
            if( res ) {
                SweetAlertToaster().fire();
            }
        } );

    }



  // Editing a Pinterest board's section reuses this window.
  const isBoardEdit = type == 'pinterest' && !!singlePinterestBoard;

  return (
    <DashModal isOpen={profileDataModal} onRequestClose={closeProfileDataModal}>
        <ModalHead
            title={isBoardEdit ? __('Edit board', 'wp-scheduled-posts') : __('Choose profiles', 'wp-scheduled-posts')}
            onClose={closeProfileDataModal}
        />
        {requestSending ? (
            <div className="wpsp-cm-body">
                <div className="wpsp-cm-loading" role="status">
                    <span className="wpsp-cm-spinner" aria-hidden="true" />
                    {error
                    ? error
                    : __(
                        "Generating Token & Fetching User Data",
                        "wp-scheduled-posts"
                        )}
                </div>
            </div>
        ) : (
            <>
                <div className="wpsp-cm-body">
                    <ModalHero
                        logo={props?.modal?.logo}
                        title={props?.label}
                        text={isBoardEdit ? __('Pick the section this board pins to.', 'wp-scheduled-posts') : __('Pick the profiles SchedulePress shares your posts to.', 'wp-scheduled-posts')}
                    />
                    {isErrorMessage && (
                        <ProfileLimitNotice />
                    )}
                    {error && (
                        <p className="wpsp-cm-error" role="alert">{error}</p>
                    )}
                    {/* A failed connect has no accounts to list; the empty list would add a Save button and a "no boards" line. */}
                    {/* @ts-ignore */}
                    { !error && (
                        {
                            facebook: (
                                <Facebook
                                    page={fbPage}
                                    group={fbGroup}
                                    addProfileToggle={addProfileToggle}
                                    savedProfile={addSavedProfile}
                                />
                            ),
                            twitter: (
                                <Twitter
                                    platform={type}
                                    data={responseData}
                                    addProfileToggle={addProfileToggle}
                                    savedProfile={addSavedProfile}
                                />
                            ),
                            linkedin: (
                                <Linkedin
                                    platform={type}
                                    data={linkedInData}
                                    addProfileToggle={addProfileToggle}
                                    savedProfile={addSavedProfile}
                                />
                            ),
                            pinterest: (
                                <Pinterest
                                    platform={type}
                                    data={responseData}
                                    boards={pinterestBoards}
                                    fetchSectionData={fetchSectionData}
                                    noSection={noSection}
                                    addProfileToggle={addPinterestProfileToggle}
                                    savedProfile={addSavedProfile}
                                    singlePinterestBoard={singlePinterestBoard}
                                    setProfileEditModal={setProfileEditModal}
                                />
                              ),
                              instagram: (
                                <Instagram
                                    platform={type}
                                    data={instagramProfiles}
                                    addProfileToggle={addProfileToggle}
                                    savedProfile={addSavedProfile}
                                />
                              ),
                              threads: (
                                <Threads
                                    profiles={threadsProfiles}
                                    addProfileToggle={addProfileToggle}
                                    savedProfile={addSavedProfile}
                                />
                              ),
                        }[type] ?? (
                            // A platform registered by an extension. Its profile
                            // list comes back in the same shape, so the generic
                            // list is all that is needed.
                            <PlatformProfileList
                                profiles={extensionProfiles ?? []}
                                addProfileToggle={addProfileToggle}
                                savedProfile={addSavedProfile}
                            />
                        )
                    )}
                </div>
            </>
        )}
    </DashModal>
  )
}

export default SocialModal