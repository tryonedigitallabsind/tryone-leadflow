<?php

return [
    // The first account can always register.
    'registration' => filter_var(env('LEADFLOW_ALLOW_REGISTRATION', true), FILTER_VALIDATE_BOOL),
    'import_max_rows' => 5000,
    'sources' => ['website', 'referral', 'social_media', 'advertisement', 'phone', 'email', 'manual', 'import', 'other'],
    'lead_statuses' => ['new', 'contacted', 'qualified', 'unqualified', 'converted'],
    'priorities' => ['low', 'medium', 'high'],
    // name, probability, type
    'stages' => [['New', 10, 'open'], ['Contacted', 20, 'open'], ['Qualified', 40, 'open'], ['Proposal', 60, 'open'],
        ['Negotiation', 80, 'open'], ['Won', 100, 'won'], ['Lost', 0, 'lost']],
    // label, field, operator, value, points
    'scoring' => [
        ['Valid email', 'email', 'valid_email', null, 15], ['Valid phone', 'phone', 'valid_phone', null, 15],
        ['Has a business website', 'website', 'filled', null, 10], ['Referral', 'source', 'equals', 'referral', 15],
        ['Engaged (contacted or qualified)', 'status', 'in', 'contacted,qualified', 15],
        ['Estimated value 50,000 or more', 'estimated_value', 'at_least', '50000', 20],
        ['Follow-up scheduled or done', 'follow_ups', 'at_least', '1', 10],
    ],
];
