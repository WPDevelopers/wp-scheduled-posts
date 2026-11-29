import apiFetch from '@wordpress/api-fetch';
import { FormBuilder, useBuilderContext } from "quickbuilder";
import React, { useCallback, useEffect, useRef, useState } from "react";
import Content from "./Content";
// @ts-ignore: plain JSX module
import SettingsShell from "./SettingsShell";
import { SweetAlertProMsg, SweetAlertToaster } from './ToasterMsg';

// Ignores key and profile order, so a list a field re-sorts on load is not a change.
const normalize = (value) => {
  if (Array.isArray(value)) {
    const items = value.map(normalize);
    const byId = items.every((item) => item && typeof item === 'object' && 'id' in item);
    return byId ? [...items].sort((a, b) => String(a.id).localeCompare(String(b.id))) : items;
  }
  if (value && typeof value === 'object') {
    // An empty key a field adds on load (Manual Scheduler's weekdata) is not a change.
    return Object.keys(value).sort().reduce((out, key) => {
      const item = normalize(value[key]);
      return item === null ? out : { ...out, [key]: item };
    }, {});
  }
  return value ?? null;
};
const stable = (value) => JSON.stringify(normalize(value));

// Ids of the network tabs on Social Templates (`layouts_facebook`, ...), from the settings tree.
const templateTabIds = (node) => {
  if (!node || typeof node !== 'object') {
    return [];
  }
  if (node.name === 'tab_social_template' && node.fields) {
    return Object.values(node.fields).map((tab: any) => tab?.id).filter(Boolean);
  }
  for (const child of Object.values(node)) {
    const ids = templateTabIds(child);
    if (ids.length) {
      return ids;
    }
  }
  return [];
};

const SettingsInner = (props) => {
  const builderContext = useBuilderContext();
  const [ isProAlertModal, setProAlertModal] = useState(false);
  // Changes save on their own; the frame shows whether the last one went through.
  const [ saveState, setSaveState ] = useState('');
  const onChange = (event) => {
    builderContext.setActiveTab(event?.target?.value);
  };
  builderContext.submit.onSubmit = useCallback((event, context) => {
    context.setSubmitting(true);
    apiFetch( {
        path  : 'wp-scheduled-posts/v1/settings',
        method: 'POST',
        data  : context.values,
    } ).then( ( res ) => {
        if( res ) {
          SweetAlertToaster().fire();
        }
    } );
  }, []);

  // Each setting as last saved, so only the fields the user changed are posted.
  const saved = useRef(null);
  const touched = useRef(false);

  useEffect(() => {
    const mark = () => { touched.current = true; };
    const events = ['pointerdown', 'keydown', 'input', 'change'];
    events.forEach((name) => document.addEventListener(name, mark, true));
    return () => events.forEach((name) => document.removeEventListener(name, mark, true));
  }, []);

  useEffect(() => {
    const values = builderContext.values || {};
    // `tab_*` keys only remember which inner tab is open: switching tabs is not a change to save.
    const current = Object.keys(values).filter((key) => !key.startsWith('tab_')).reduce((out, key) => ({ ...out, [key]: stable(values[key]) }), {});
    // Fields settle their own values while loading; that is not a change to save.
    if (saved.current === null || !touched.current) {
      saved.current = current;
      return;
    }
    const changed = Object.keys(current).filter((key) => current[key] !== saved.current[key]);
    if (!changed.length) {
      return;
    }
    const timer = setTimeout(() => {
      setSaveState('saving');
      apiFetch( {
          path  : 'wp-scheduled-posts/v1/settings',
          method: 'POST',
          data  : changed.reduce((out, key) => ({ ...out, [key]: values[key] }), {}),
      } ).then( () => {
          changed.forEach((key) => { saved.current[key] = current[key]; });
          setSaveState('saved');
      } ).catch( () => setSaveState('error') );
    }, 100);
    return () => clearTimeout(timer);
  }, [builderContext.values]);

  useEffect(() => {
    builderContext.registerAlert('pro_alert', (props) => {
      return {
        fire: () => {
          SweetAlertProMsg();
        },
      };
    });
    // https://schedule.test/wp-admin/admin.php?page=schedulepress-calendar
    // check if page param = schedulepress-calendar
    const urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('page') === 'schedulepress-calendar') {
      // set active tab to layout_calendar
      builderContext.setActiveTab('layout_calendar');
    }
    if(urlParams.get('page') === 'schedulepress' && urlParams.get('tab') === 'advanced-schedule') {
      builderContext.setActiveTab('layout_scheduling_hub');
    }
    if(urlParams.get('page') === 'schedulepress' && urlParams.get('tab') === 'license') {
      // set active tab to layout_calendar
      builderContext.setActiveTab('layout_license');
    }
    if(urlParams.get('page') === 'schedulepress' && urlParams.get('tab') === 'general') {
      // set active tab to layout_calendar
      builderContext.setActiveTab('layout_general');
    }
    if(urlParams.get('page') === 'schedulepress' && urlParams.get('tab') === 'social-profile') {
      // set active tab to layout_calendar
      builderContext.setActiveTab('layout_social_profile');
    }

  }, [])

  // Social Templates: `&network=x` opens that network (Social Profile's Template button), and the address bar follows.
  const templateTab = builderContext.values?.tab_social_template;
  useEffect(() => {
    const open = () => {
      const params = new URLSearchParams(window.location.search);
      const id = 'layouts_' + (params.get('network') || '');
      if (params.get('tab') === 'layout_social_template' && templateTabIds(props?.settings).includes(id)) {
        builderContext.setFieldValue('tab_social_template', id);
      }
    };
    open();
    window.addEventListener('popstate', open);
    return () => window.removeEventListener('popstate', open);
  }, []);
  useEffect(() => {
    const url = new URL(window.location.href);
    const network = String(templateTab || '').replace(/^layouts_/, '');
    if (builderContext.config.active === 'layout_social_template' && network && url.searchParams.get('network') !== network) {
      url.searchParams.set('network', network);
      window.history.replaceState(window.history.state, '', url.toString());
    }
  }, [templateTab, builderContext.config.active]);

  // quickbuilder's inner tabs are plain <li>s: make them reachable and usable from the keyboard.
  useEffect(() => {
    const root = document.querySelector('.wpsp-admin-wrapper');
    if (!root) {
      return;
    }
    const prepare = () => root.querySelectorAll('.wprf-tab-nav-item:not([tabindex])').forEach((item) => {
      item.setAttribute('tabindex', '0');
      item.setAttribute('role', 'button');
    });
    const onKey = (e) => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target?.classList?.contains('wprf-tab-nav-item')) {
        e.preventDefault();
        e.target.click();
      }
    };
    prepare();
    const observer = new MutationObserver(prepare);
    observer.observe(root, { childList: true, subtree: true });
    root.addEventListener('keydown', onKey);
    return () => {
      observer.disconnect();
      root.removeEventListener('keydown', onKey);
    };
  }, []);

  // Same order as the old tab bar (by priority).
  const tabs = Object.values(props?.settings?.tabs || {})
    .filter((t: any) => t && t.id && t.label)
    .sort((a: any, b: any) => (a.priority ?? 10) - (b.priority ?? 10));

  return (
    <SettingsShell
      tabs={tabs}
      active={builderContext.config.active}
      setActiveTab={builderContext.setActiveTab}
      shell={props.shell}
      freeVersion={props.free_version}
      proVersion={props.pro_version}
      saveState={saveState}
    >
      <div className="wpsp-admin-wrapper">
        <Content>
          <FormBuilder {...builderContext} value={builderContext.config.active} onChange={onChange} />
        </Content>
      </div>
    </SettingsShell>
  );
};

export default SettingsInner;
