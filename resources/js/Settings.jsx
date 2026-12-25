import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { label } from './format';
import { Field, Page, State, useAction, useLoad, when } from './ui';

const ROLES = ['admin', 'manager', 'sales', 'viewer'];
const roleName = (r) => ({ admin: 'Admin', manager: 'Manager', sales: 'Sales executive', viewer: 'Read only' }[r]);

function useSubmit(reload) {
  const { run, view } = useAction();
  const send = async (path, method, body, message = 'Saved.') => {
    const result = await run(() => api(path, { method, body }), message);
    if (result) await reload?.();
    return result;
  };
  return { send, view };
}

function Members() {
  const { can, refresh } = useApp();
  const members = useLoad(() => api('users'), []);
  const invites = useLoad(() => (can.admin ? api('invitations') : Promise.resolve([])), []);
  const { send, view } = useSubmit(async () => { await members.reload(); await invites.reload(); await refresh(); });
  const [form, setForm] = useState({ email: '', role: 'sales' });
  const [link, setLink] = useState(null);
  const invite = async (e) => {
    e.preventDefault();
    const result = await send('invitations', 'POST', form, 'Invitation created.');
    if (result) { setLink(result); setForm({ ...form, email: '' }); }
  };
  return (
    <>
      {view}
      <State state={members}><div className="scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th></th></tr></thead>
        <tbody>{members.data?.map((m) => <tr key={m.id}><td>{m.name}</td><td>{m.email}</td>
          <td>{can.admin ? <select aria-label={`Role of ${m.name}`} value={m.role} onChange={(e) => send(`users/${m.id}`, 'PUT', { role: e.target.value })}>{ROLES.map((r) => <option key={r} value={r}>{roleName(r)}</option>)}</select> : roleName(m.role)}</td>
          <td>{can.admin && <button className="link" onClick={() => window.confirm(`Remove ${m.name}? Their records become unassigned.`) && send(`users/${m.id}`, 'DELETE', undefined, 'Removed.')}>Remove</button>}</td></tr>)}</tbody></table></div></State>
      {can.admin && <>
        <h2>Invite someone</h2>
        <form className="row" onSubmit={invite}>
          <input type="email" required aria-label="Email to invite" placeholder="name@company.com" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          <select aria-label="Role for invitation" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>{ROLES.map((r) => <option key={r} value={r}>{roleName(r)}</option>)}</select>
          <button className="primary">Invite</button>
        </form>
        {link && <p className="note">{link.emailed ? 'Email sent. ' : 'Email is not configured, so share this link yourself (shown once): '}<code>{link.link}</code></p>}
        <ul className="plain">{invites.data?.map((i) => <li key={i.id}><span>{i.email} · {roleName(i.role)} · expires {when(i.expires_at)}</span><button className="link" onClick={() => send(`invitations/${i.id}`, 'DELETE', undefined, 'Invitation withdrawn.')}>Withdraw</button></li>)}</ul>
      </>}
    </>
  );
}

function Stages() {
  const { pipelines, can, refresh } = useApp();
  const [id, setId] = useState(pipelines[0]?.id);
  const current = pipelines.find((p) => p.id === id) ?? pipelines[0];
  return (
    <>
      <div className="row">
        <select aria-label="Pipeline to edit" value={current.id} onChange={(e) => setId(Number(e.target.value))}>{pipelines.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
        {can.manage && <button onClick={async () => { const name = window.prompt('Name of the new pipeline'); if (name) { const p = await api('pipelines', { method: 'POST', body: { name } }); await refresh(); setId(p.id); } }}>New pipeline</button>}
      </div>
      <StageEditor key={current.id} pipeline={current} />
    </>
  );
}

function StageEditor({ pipeline }) {
  const { can, refresh } = useApp();
  const [name, setName] = useState(pipeline.name);
  const [stages, setStages] = useState(pipeline.stages);
  const { send, view } = useSubmit(refresh);
  const set = (i, patch) => setStages(stages.map((s, j) => (j === i ? { ...s, ...patch } : s)));
  const swap = (i, j) => { const next = [...stages]; [next[i], next[j]] = [next[j], next[i]]; setStages(next); };
  return (
    <form onSubmit={(e) => { e.preventDefault(); send(`pipelines/${pipeline.id}`, 'PUT', { name, stages }).then((r) => r && setStages(r.stages)); }}>
      <Field label="Pipeline name"><input value={name} required disabled={!can.manage} onChange={(e) => setName(e.target.value)} /></Field>
      {stages.map((s, i) => (
        <div className="row" key={s.id ?? `new${i}`}>
          <input aria-label="Stage name" value={s.name} required disabled={!can.manage} onChange={(e) => set(i, { name: e.target.value })} />
          <input aria-label="Probability" type="number" min="0" max="100" value={s.probability} disabled={!can.manage} onChange={(e) => set(i, { probability: Number(e.target.value) })} />
          <select aria-label="Stage type" value={s.type} disabled={!can.manage} onChange={(e) => set(i, { type: e.target.value })}><option value="open">Open</option><option value="won">Won</option><option value="lost">Lost</option></select>
          {can.manage && <><button type="button" disabled={i === 0} onClick={() => swap(i, i - 1)} aria-label="Move up">↑</button><button type="button" disabled={i === stages.length - 1} onClick={() => swap(i, i + 1)} aria-label="Move down">↓</button><button type="button" onClick={() => setStages(stages.filter((_, j) => j !== i))}>Remove</button></>}
        </div>
      ))}
      {view}
      {can.manage && <div className="row"><button type="button" onClick={() => setStages([...stages, { name: '', probability: 0, type: 'open' }])}>Add stage</button><button className="primary">Save pipeline</button></div>}
    </form>
  );
}

function CustomFields() {
  const { customFields, can, refresh } = useApp();
  const [form, setForm] = useState({ entity: 'lead', label: '', type: 'text', options: '' });
  const { send, view } = useSubmit(refresh);
  const choice = form.type === 'dropdown' || form.type === 'multiselect';
  const add = async (e) => {
    e.preventDefault();
    if (await send('custom-fields', 'POST', { ...form, options: choice ? form.options.split(',').map((o) => o.trim()).filter(Boolean) : [] })) setForm({ ...form, label: '', options: '' });
  };
  return (
    <>
      <ul className="plain">{customFields.map((f) => <li key={f.id}><span>{label(f.entity)}: {f.label} ({f.type}{f.options?.length ? `: ${f.options.join(', ')}` : ''})</span>{can.manage && <button className="link" onClick={() => send(`custom-fields/${f.id}`, 'DELETE', undefined, 'Removed.')}>Remove</button>}</li>)}</ul>
      {can.manage && <form className="row" onSubmit={add}>
        <select aria-label="Field belongs to" value={form.entity} onChange={(e) => setForm({ ...form, entity: e.target.value })}>{['lead', 'contact', 'company', 'deal'].map((v) => <option key={v} value={v}>{label(v)}</option>)}</select>
        <input aria-label="Field label" placeholder="Field label" required value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
        <select aria-label="Field type" value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>{['text', 'number', 'date', 'dropdown', 'multiselect', 'boolean'].map((v) => <option key={v} value={v}>{label(v)}</option>)}</select>
        {choice && <input aria-label="Options" placeholder="Options, comma separated" required value={form.options} onChange={(e) => setForm({ ...form, options: e.target.value })} />}
        <button>Add field</button>
      </form>}
      {view}
    </>
  );
}

function Scoring() {
  const { can } = useApp();
  const state = useLoad(() => api('scoring'), []);
  const blank = { label: '', field: 'email', operator: 'filled', value: '', points: 10 };
  const [form, setForm] = useState(blank);
  const { send, view } = useSubmit(state.reload);
  const add = async (e) => { e.preventDefault(); if (await send('scoring', 'POST', form, 'Rule added and leads rescored.')) setForm(blank); };
  return (
    <State state={state}>{state.data && <>
      <p className="muted">A lead&rsquo;s score is the sum of the rules it matches. These are plain rules, not AI.</p>
      <ul className="plain">{state.data.rules.map((r) => <li key={r.id}><span>{r.label}: {label(r.field)} {label(r.operator).toLowerCase()} {r.value} → {r.points} points</span>
        {can.manage && <span className="row"><label className="check"><input type="checkbox" checked={r.active} onChange={(e) => send(`scoring/${r.id}`, 'PUT', { ...r, active: e.target.checked }, 'Leads rescored.')} /> Active</label><button className="link" onClick={() => send(`scoring/${r.id}`, 'DELETE', undefined, 'Removed.')}>Remove</button></span>}</li>)}</ul>
      {can.manage && <form className="row" onSubmit={add}>
        <input aria-label="Rule name" placeholder="Rule name" required value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
        <select aria-label="Rule field" value={form.field} onChange={(e) => setForm({ ...form, field: e.target.value })}>{state.data.fields.map((v) => <option key={v} value={v}>{label(v)}</option>)}</select>
        <select aria-label="Rule operator" value={form.operator} onChange={(e) => setForm({ ...form, operator: e.target.value })}>{state.data.operators.map((v) => <option key={v} value={v}>{label(v)}</option>)}</select>
        <input aria-label="Rule value" placeholder="Value" value={form.value ?? ''} onChange={(e) => setForm({ ...form, value: e.target.value })} />
        <input aria-label="Points" type="number" min="-100" max="100" required value={form.points} onChange={(e) => setForm({ ...form, points: Number(e.target.value) })} />
        <button>Add rule</button>
      </form>}
      {view}
    </>}</State>
  );
}

function Account() {
  const { session, refresh, can } = useApp();
  const org = session.organization;
  const [profile, setProfile] = useState({ name: session.user.name, email: session.user.email, current_password: '', password: '', password_confirmation: '' });
  const [organization, setOrganization] = useState({ name: org.name, timezone: org.timezone, currency: org.currency ?? 'INR' });
  const a = useSubmit(refresh);
  const b = useSubmit(refresh);
  const input = (state, set, key, props) => <input value={state[key]} onChange={(e) => set({ ...state, [key]: e.target.value })} {...props} />;
  return (
    <div className="columns">
      <form className="card" onSubmit={async (e) => { e.preventDefault(); if (await a.send('profile', 'PUT', profile)) setProfile({ ...profile, current_password: '', password: '', password_confirmation: '' }); }}>
        <h2>Your profile</h2>
        <Field label="Name">{input(profile, setProfile, 'name', { required: true })}</Field>
        <Field label="Email">{input(profile, setProfile, 'email', { type: 'email', required: true })}</Field>
        <Field label="New password" help="Leave blank to keep the current one.">{input(profile, setProfile, 'password', { type: 'password', autoComplete: 'new-password' })}</Field>
        <Field label="Repeat new password">{input(profile, setProfile, 'password_confirmation', { type: 'password', autoComplete: 'new-password' })}</Field>
        <Field label="Current password">{input(profile, setProfile, 'current_password', { type: 'password', autoComplete: 'current-password', required: true })}</Field>
        {a.view}<button className="primary">Save profile</button>
      </form>
      <div className="card">
        <form onSubmit={(e) => { e.preventDefault(); b.send('organization', 'PUT', organization); }}>
          <h2>Organization</h2>
          <Field label="Organization name">{input(organization, setOrganization, 'name', { required: true, disabled: !can.admin })}</Field>
          <Field label="Time zone">{input(organization, setOrganization, 'timezone', { required: true, disabled: !can.admin, list: 'zones' })}</Field>
          <datalist id="zones">{Intl.supportedValuesOf('timeZone').map((z) => <option key={z} value={z} />)}</datalist>
          <Field label="Currency" help="Three letters, for example INR.">{input(organization, setOrganization, 'currency', { required: true, maxLength: 3, disabled: !can.admin })}</Field>
          {b.view}{can.admin && <button className="primary">Save organization</button>}
        </form>
        <button onClick={() => { const name = window.prompt('Name of the new organization'); if (name) b.send('organizations', 'POST', { name }, 'Organization created.'); }}>Create another organization</button>
      </div>
    </div>
  );
}

function Tokens() {
  const state = useLoad(() => api('tokens'), []);
  const [token, setToken] = useState('');
  const { send, view } = useSubmit(state.reload);
  const create = async () => { const name = window.prompt('What is this token for?'); if (!name) return; const r = await send('tokens', 'POST', { name }, 'Token created.'); if (r) setToken(r.token); };
  return (
    <>
      <p className="muted">Tokens call the REST API at <code>/api/v1</code> with your role in this organization. See docs/API.md.</p>
      <button onClick={create}>New token</button>
      {token && <p className="note">Copy it now; it is not shown again: <code data-testid="token">{token}</code></p>}
      {view}
      <ul className="plain">{state.data?.map((t) => <li key={t.id}><span>{t.name} · last used {when(t.last_used_at)}</span><button className="link" onClick={() => send(`tokens/${t.id}`, 'DELETE', undefined, 'Revoked.')}>Revoke</button></li>)}</ul>
    </>
  );
}

function Audit() {
  const state = useLoad(() => api('audit'), []);
  return (
    <State state={state} empty={{ when: (d) => !d.data.length, text: 'Nothing logged yet.' }}>
      <div className="scroll"><table><thead><tr><th>When</th><th>Action</th><th>Detail</th></tr></thead><tbody>{state.data?.data.map((a) => <tr key={a.id}><td>{when(a.created_at)}</td><td>{a.action}</td><td>{a.detail}</td></tr>)}</tbody></table></div>
      <p className="muted">Latest {state.data?.data.length} entries.</p>
    </State>
  );
}

export default function Settings() {
  const { can } = useApp();
  const tabs = { account: ['Account', Account], members: ['Members', Members], pipelines: ['Pipelines', Stages], fields: ['Custom fields', CustomFields], scoring: ['Lead scoring', Scoring], api: ['API tokens', Tokens], ...(can.admin && { audit: ['Audit log', Audit] }) };
  const [tab, setTab] = useState('account');
  const Panel = tabs[tab][1];
  return (
    <Page title="Settings">
      <div className="row tabs">{Object.entries(tabs).map(([k, [name]]) => <button key={k} aria-pressed={tab === k} onClick={() => setTab(k)}>{name}</button>)}</div>
      <Panel />
    </Page>
  );
}
