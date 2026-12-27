import { NavItem } from './nav';

export type SearchEntry = {
    label: string;
    page: string;      // nav item id
    pageLabel: string;
    section: string;   // nearest labelled parent
    name?: string;     // quickbuilder field name, to scroll to
};

const plain = (label: any) => (typeof label === 'string' ? label.replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').replace(/:$/, '').trim() : '');

const asArray = (fields: any): any[] => {
    if (Array.isArray(fields)) {
        return fields;
    }
    return fields && typeof fields === 'object' ? Object.values(fields) : [];
};

// Every labelled setting, plus the pages themselves.
export const buildSearchIndex = (tabs: any[], items: NavItem[]): SearchEntry[] => {
    const entries: SearchEntry[] = items.map((item) => ({ label: item.label, page: item.id, pageLabel: item.label, section: '' }));
    const seen = new Set<string>();

    const walk = (fields: any, page: NavItem, section: string) => {
        asArray(fields).forEach((field) => {
            if (!field || typeof field !== 'object') {
                return;
            }
            const label = plain(field.label) || plain(field.title);
            if (label && field.name && field.type !== 'tab') {
                const key = page.id + '|' + label.toLowerCase();
                if (!seen.has(key)) {
                    seen.add(key);
                    entries.push({ label, page: page.id, pageLabel: page.label, section, name: field.name });
                }
            }
            if (field.fields) {
                walk(field.fields, page, label || section);
            }
        });
    };

    (tabs || []).forEach((tab) => {
        const page = items.find((item) => item.id === tab.id);
        if (page) {
            walk(tab.fields, page, '');
        }
    });

    return entries;
};

export const searchEntries = (entries: SearchEntry[], query: string, limit = 8): SearchEntry[] => {
    const q = query.trim().toLowerCase();
    if (!q) {
        return [];
    }
    const starts: SearchEntry[] = [];
    const contains: SearchEntry[] = [];
    entries.forEach((entry) => {
        const label = entry.label.toLowerCase();
        if (label.startsWith(q)) {
            starts.push(entry);
        } else if (label.includes(q) || entry.section.toLowerCase().includes(q)) {
            contains.push(entry);
        }
    });
    return starts.concat(contains).slice(0, limit);
};
