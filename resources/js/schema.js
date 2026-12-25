const opt = (values) => values.map((v) => [v, v]);

export const SOURCES = ['website', 'referral', 'social_media', 'advertisement', 'phone', 'email', 'manual', 'import', 'other'];
export const STATUSES = ['new', 'contacted', 'qualified', 'unqualified', 'converted'];
export const PRIORITIES = ['low', 'medium', 'high'];

// [name, label, type, choices]
export const FIELDS = {
  lead: [['name', 'Name'], ['company_name', 'Company'], ['email', 'Email', 'email'], ['phone', 'Phone'], ['whatsapp', 'WhatsApp'], ['website', 'Website'], ['location', 'Location'],
    ['industry', 'Industry'], ['source', 'Source', 'select', opt(SOURCES)], ['status', 'Status', 'select', opt(STATUSES)], ['priority', 'Priority', 'select', opt(PRIORITIES)],
    ['estimated_value', 'Estimated value', 'number'], ['owner_id', 'Owner', 'owner'], ['notes', 'Description', 'textarea']],
  contact: [['name', 'Name'], ['email', 'Email', 'email'], ['phone', 'Phone'], ['job_title', 'Job title'], ['company_id', 'Company', 'company'], ['address', 'Address'], ['owner_id', 'Owner', 'owner'], ['notes', 'Description', 'textarea']],
  company: [['name', 'Name'], ['website', 'Website'], ['industry', 'Industry'], ['size', 'Size'], ['location', 'Location'], ['owner_id', 'Owner', 'owner'], ['notes', 'Description', 'textarea']],
  deal: [['title', 'Title'], ['value', 'Value', 'number'], ['stage_id', 'Stage', 'stage'], ['probability', 'Probability %', 'number'], ['expected_close', 'Expected close', 'date'],
    ['company_id', 'Company', 'company'], ['contact_id', 'Contact', 'contact'], ['owner_id', 'Owner', 'owner'], ['lost_reason', 'Lost reason'], ['notes', 'Description', 'textarea']],
  task: [['title', 'Title'], ['type', 'Type', 'select', [['task', 'task'], ['follow_up', 'follow_up']]], ['due_at', 'Due', 'datetime-local'], ['remind_at', 'Remind at', 'datetime-local'],
    ['priority', 'Priority', 'select', opt(PRIORITIES)], ['recurrence', 'Repeat', 'select', opt(['none', 'daily', 'weekly', 'monthly'])], ['owner_id', 'Assigned to', 'owner'], ['description', 'Description', 'textarea']],
};

export const ENTITIES = {
  leads: { type: 'lead', title: 'Leads', one: 'lead', columns: ['name', 'company_name', 'status', 'source', 'owner_id', 'estimated_value', 'score'], filters: ['status', 'source', 'priority', 'owner_id'] },
  contacts: { type: 'contact', title: 'Contacts', one: 'contact', columns: ['name', 'email', 'phone', 'job_title', 'owner_id'], filters: ['owner_id'] },
  companies: { type: 'company', title: 'Companies', one: 'company', columns: ['name', 'industry', 'location', 'website', 'owner_id'], filters: ['owner_id'] },
  deals: { type: 'deal', title: 'Deals', one: 'deal', columns: ['title', 'value', 'status', 'probability', 'expected_close', 'owner_id'], filters: ['status', 'owner_id'] },
};
