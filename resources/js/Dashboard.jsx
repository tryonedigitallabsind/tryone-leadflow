import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { label, money, query } from './format';
import { SOURCES } from './schema';
import { Page, State, useLoad } from './ui';

function Bars({ rows }) {
  const max = Math.max(1, ...rows.map((r) => r.total));
  return (<ul className="plain bars">{rows.map((r) => <li key={r.name}><span>{r.name}</span><i style={{ width: `${(r.total / max) * 100}%` }} /><strong>{r.total}</strong></li>)}</ul>);
}

export default function Dashboard() {
  const { members, pipelines, currency } = useApp();
  const [filters, setFilters] = useState({ from: '', to: '', owner_id: '', pipeline_id: '', source: '', industry: '', deal_status: '' });
  const state = useLoad(() => api(`reports?${query(filters)}`), [filters]);
  const set = (k) => (e) => setFilters({ ...filters, [k]: e.target.value });
  const select = (key, title, options) => <select aria-label={title} value={filters[key]} onChange={set(key)}><option value="">{title}: all</option>{options.map(([v, t]) => <option key={v} value={v}>{t}</option>)}</select>;
  const r = state.data;
  const stat = (title, value) => <div className="stat" key={title}><span>{title}</span><strong>{value}</strong></div>;

  return (
    <Page title="Dashboard">
      <div className="row filters">
        <label className="check">From <input type="date" value={filters.from} onChange={set('from')} /></label>
        <label className="check">To <input type="date" value={filters.to} onChange={set('to')} /></label>
        {select('owner_id', 'User', members.map((m) => [m.user_id, m.name]))}
        {select('pipeline_id', 'Pipeline', pipelines.map((p) => [p.id, p.name]))}
        {select('source', 'Source', SOURCES.map((s) => [s, label(s)]))}
        <input aria-label="Industry" placeholder="Industry" value={filters.industry} onChange={set('industry')} />
        {select('deal_status', 'Deal status', ['open', 'won', 'lost'].map((s) => [s, label(s)]))}
      </div>
      <State state={state}>{r && <>
        <div className="stats">
          {stat('Total leads', r.leads.total)}{stat('New leads', r.leads.new)}{stat('Qualified leads', r.leads.qualified)}{stat('Converted leads', r.leads.converted)}
          {stat('Lead conversion', `${r.leads.conversion_rate}%`)}{stat('Active deals', r.deals.active)}{stat('Won deals', r.deals.won)}{stat('Lost deals', r.deals.lost)}
          {stat('Pipeline value', money(r.deals.pipeline_value, currency))}{stat('Weighted value', money(r.deals.weighted_value, currency))}{stat('Won value', money(r.deals.won_value, currency))}
          {stat('Win rate', `${r.deals.win_rate}%`)}{stat('Overdue follow-ups', r.tasks.overdue_follow_ups)}{stat('Tasks completed', r.tasks.completed)}
        </div>
        <div className="columns">
          <section className="card"><h2>Lead sources</h2>{r.leads.sources.length ? <Bars rows={r.leads.sources.map((s) => ({ name: label(s.source), total: s.total }))} /> : <p className="muted">No leads yet.</p>}</section>
          <section className="card"><h2>Lead status</h2>{r.leads.statuses.length ? <Bars rows={r.leads.statuses.map((s) => ({ name: label(s.status), total: s.total }))} /> : <p className="muted">No leads yet.</p>}</section>
        </div>
        <section className="card"><h2>Sales performance</h2><div className="scroll"><table>
          <thead><tr><th>User</th><th>Leads</th><th>Deals won</th><th>Won value</th><th>Open value</th></tr></thead>
          <tbody>{r.performance.map((p) => <tr key={p.user_id}><td>{p.name}</td><td>{p.leads}</td><td>{p.won}</td><td>{money(p.won_value, currency)}</td><td>{money(p.open_value, currency)}</td></tr>)}</tbody>
        </table></div></section>
      </>}</State>
    </Page>
  );
}
