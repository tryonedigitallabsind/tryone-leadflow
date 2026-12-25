import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { label, money, query } from './format';
import { RecordForm } from './forms';
import { ENTITIES, PRIORITIES, SOURCES, STATUSES } from './schema';
import { TaskList } from './Tasks';
import { Badge, go, Page, State, useAction, useLoad, when } from './ui';

export function Cell({ name, record }) {
  const { members, currency } = useApp();
  const v = record[name];
  if (name === 'owner_id') return members.find((m) => m.user_id === v)?.name ?? '—';
  if (name === 'value' || name === 'estimated_value') return money(v, currency);
  if (name === 'status') return <Badge status={v} />;
  if (name === 'source') return label(v);
  if (name === 'expected_close') return v ? String(v).slice(0, 10) : '—';
  return v ?? '—';
}

const column = (c) => ({ owner_id: 'Owner', company_name: 'Company', estimated_value: 'Value', job_title: 'Job title', expected_close: 'Expected close' }[c] ?? label(c));

export function List({ entity }) {
  const config = ENTITIES[entity];
  const { members, can, currency } = useApp();
  const [params, setParams] = useState({ q: '', status: '', source: '', priority: '', owner_id: '', tag: '', archived: '' });
  const [page, setPage] = useState(1);
  const [adding, setAdding] = useState(false);
  const { run, view } = useAction();
  const state = useLoad(() => api(`${entity}?${query({ ...params, page })}`), [entity, params, page]);
  const saved = useLoad(() => api(`filters?entity=${config.type}`), [entity]);
  const change = (patch) => { setPage(1); setParams({ ...params, ...patch }); };
  const choices = { status: entity === 'deals' ? ['open', 'won', 'lost'] : STATUSES, source: SOURCES, priority: PRIORITIES };

  const saveView = async () => {
    const name = window.prompt('Name this view');
    if (!name) return;
    if (await run(() => api('filters', { method: 'POST', body: { entity: config.type, name, query: params } }), 'View saved.')) saved.reload();
  };

  return (
    <Page title={config.title} actions={<>
      {can.manage && <a className="button" href={`/app-api/export/${entity}?${query(params)}`} download>Export CSV</a>}
      {can.write && <button className="primary" onClick={() => setAdding(!adding)}>New {config.one}</button>}
    </>}>
      {adding && <RecordForm type={config.type} onCancel={() => setAdding(false)} onSaved={(r) => go(`/${entity}/${r.id}`)} />}
      <div className="row filters">
        <input type="search" aria-label="Search" placeholder={`Search ${config.title.toLowerCase()}`} value={params.q} onChange={(e) => change({ q: e.target.value })} />
        {config.filters.map((f) => (
          <select key={f} aria-label={column(f)} value={params[f]} onChange={(e) => change({ [f]: e.target.value })}>
            <option value="">{column(f)}: all</option>
            {f === 'owner_id' ? members.map((m) => <option key={m.user_id} value={m.user_id}>{m.name}</option>) : choices[f].map((v) => <option key={v} value={v}>{label(v)}</option>)}
          </select>
        ))}
        <input aria-label="Tag" placeholder="Tag" value={params.tag} onChange={(e) => change({ tag: e.target.value })} />
        {entity === 'leads' && <label className="check"><input type="checkbox" checked={!!params.archived} onChange={(e) => change({ archived: e.target.checked ? '1' : '' })} /> Archived</label>}
        {saved.data?.length > 0 && (
          <select aria-label="Saved views" value="" onChange={(e) => { const f = saved.data.find((s) => s.id === Number(e.target.value)); if (f) change({ q: '', status: '', source: '', priority: '', owner_id: '', tag: '', archived: '', ...f.query }); }}>
            <option value="">Saved views</option>{saved.data.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select>
        )}
        <button onClick={saveView}>Save view</button>
      </div>
      {view}
      <State state={state} empty={{ when: (d) => !d.data.length, text: `No ${config.title.toLowerCase()} match.` }}>
        <div className="scroll"><table>
          <thead><tr>{config.columns.map((c) => <th key={c}>{column(c)}</th>)}<th>Tags</th></tr></thead>
          <tbody>{state.data?.data.map((r) => (
            <tr key={r.id}>
              {config.columns.map((c, i) => <td key={c}>{i === 0 ? <a href={`#/${entity}/${r.id}`}>{r[c]}</a> : <Cell name={c} record={r} />}</td>)}
              <td>{r.tags?.map((t) => <span key={t} className="tag">{t}</span>)}</td>
            </tr>
          ))}</tbody>
        </table></div>
        {state.data && <div className="row pager">
          <span className="muted">{state.data.total} total{entity === 'deals' ? ` · amounts in ${currency}` : ''}</span><span className="spacer" />
          <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {state.data.current_page} of {state.data.last_page}</span>
          <button disabled={page >= state.data.last_page} onClick={() => setPage(page + 1)}>Next</button>
        </div>}
      </State>
    </Page>
  );
}

function Convert({ lead, onDone }) {
  const { pipelines } = useApp();
  const [form, setForm] = useState({ create_deal: true, title: lead.company_name || lead.name, value: lead.estimated_value ?? '', stage_id: '' });
  const { run, view } = useAction();
  const submit = async (e) => {
    e.preventDefault();
    const body = { create_deal: form.create_deal, title: form.title, value: form.value === '' ? null : form.value, stage_id: form.stage_id || null };
    if (await run(() => api(`leads/${lead.id}/convert`, { method: 'POST', body }))) onDone();
  };
  return (
    <form className="card form" onSubmit={submit}>
      <h2>Convert lead</h2>
      <p className="muted">Creates a contact (and company). Existing ones with the same email or company name are reused.</p>
      <label className="check"><input type="checkbox" checked={form.create_deal} onChange={(e) => setForm({ ...form, create_deal: e.target.checked })} /> Also create a deal</label>
      {form.create_deal && <div className="grid">
        <label className="field"><span>Deal title</span><input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
        <label className="field"><span>Value</span><input type="number" min="0" step="any" value={form.value} onChange={(e) => setForm({ ...form, value: e.target.value })} /></label>
        <label className="field"><span>Stage</span><select value={form.stage_id} onChange={(e) => setForm({ ...form, stage_id: e.target.value })}>
          <option value="">First stage</option>{pipelines.flatMap((p) => p.stages.filter((s) => s.type === 'open').map((s) => <option key={s.id} value={s.id}>{p.name}: {s.name}</option>))}
        </select></label>
      </div>}
      {view}
      <button className="primary">Convert</button>
    </form>
  );
}

export function Detail({ entity, id }) {
  const config = ENTITIES[entity];
  const { can, customFields, pipelines } = useApp();
  const state = useLoad(async () => {
    const data = await api(`${entity}/${id}`);
    data.duplicates = entity === 'leads' ? await api(`leads/${id}/duplicates`) : [];
    return data;
  }, [entity, id]);
  const [mode, setMode] = useState('');
  const [note, setNote] = useState('');
  const { run, view } = useAction();
  const act = async (path, options, message) => { const ok = await run(() => api(path, options), message); if (ok) state.reload(); return ok; };

  if (!state.data) return <Page title={config.title}><State state={state} /></Page>;
  const { record, notes, activities, tasks, contacts, deals, history, duplicates } = state.data;
  const editable = state.data.can_edit;
  const name = record.name ?? record.title;
  const fields = Object.entries(record).filter(([k, v]) => !['id', 'organization_id', 'name', 'title', 'custom', 'score', 'score_detail', 'tags', 'notes', 'updated_at', 'stage', 'company', 'contact', 'pipeline_id', 'stage_id', 'lead_id', 'company_id', 'contact_id', 'merged_into_id'].includes(k) && v !== null && v !== '');

  const addNote = async (e) => {
    e.preventDefault();
    if (await act(`${entity}/${id}/notes`, { method: 'POST', body: { body: note } })) setNote('');
  };
  const editTags = async () => {
    const value = window.prompt('Tags, separated by commas', record.tags.join(', '));
    if (value !== null) await act(`${entity}/${id}/tags`, { method: 'PUT', body: { tags: value.split(',').map((t) => t.trim()).filter(Boolean) } });
  };
  const remove = async () => {
    if (!window.confirm(`Delete "${name}" and its notes and tasks? This cannot be undone.`)) return;
    if (await run(() => api(`${entity}/${id}`, { method: 'DELETE' }))) go(`/${entity}`);
  };
  const merge = async (other) => {
    if (window.confirm(`Merge "${other.name}" into "${name}"? The other lead is archived.`)) await act(`leads/${id}/merge`, { method: 'POST', body: { lead_id: other.id } }, 'Merged.');
  };

  return (
    <Page title={name} actions={<>
      <a className="button" href={`#/${entity}`}>Back</a>
      {editable && <button onClick={() => setMode(mode === 'edit' ? '' : 'edit')}>Edit</button>}
      {editable && <button onClick={editTags}>Tags</button>}
      {entity === 'leads' && editable && !record.converted_at && !record.archived_at && <button className="primary" onClick={() => setMode(mode === 'convert' ? '' : 'convert')}>Convert</button>}
      {entity === 'leads' && editable && !record.merged_into_id && <button onClick={() => act(`leads/${id}/archive`, { method: 'POST', body: { archived: !record.archived_at } })}>{record.archived_at ? 'Restore' : 'Archive'}</button>}
      {can.manage && <button className="danger" onClick={remove}>Delete</button>}
    </>}>
      {view}
      {mode === 'edit' && <RecordForm type={config.type} record={record} onCancel={() => setMode('')} onSaved={() => { setMode(''); state.reload(); }} />}
      {mode === 'convert' && <Convert lead={record} onDone={() => { setMode(''); state.reload(); }} />}
      {duplicates.length > 0 && !record.merged_into_id && <div className="card warn">
        <strong>Possible duplicates</strong>
        {duplicates.map((d) => <div className="row" key={d.id}><a href={`#/leads/${d.id}`}>{d.name}</a><span className="muted">{d.email || d.phone}</span>{can.manage && <button onClick={() => merge(d)}>Merge into this lead</button>}</div>)}
      </div>}
      <div className="columns">
        <div>
          <section className="card">
            <h2>Details</h2>
            <dl>
              {record.stage && <><dt>Stage</dt><dd>{pipelines.find((p) => p.id === record.pipeline_id)?.name}: {record.stage.name}</dd></>}
              {record.company && <><dt>Company</dt><dd><a href={`#/companies/${record.company.id}`}>{record.company.name}</a></dd></>}
              {record.contact && <><dt>Contact</dt><dd><a href={`#/contacts/${record.contact.id}`}>{record.contact.name}</a></dd></>}
              {record.contact_id && !record.contact && <><dt>Contact</dt><dd><a href={`#/contacts/${record.contact_id}`}>Open contact</a></dd></>}
              {fields.map(([k, v]) => <div className="pair" key={k}><dt>{column(k)}</dt><dd>{k.endsWith('_at') ? when(v) : <Cell name={k} record={record} />}</dd></div>)}
              {customFields.filter((f) => f.entity === config.type && record.custom?.[f.key] != null).map((f) => <div className="pair" key={f.key}><dt>{f.label}</dt><dd>{[].concat(record.custom[f.key]).join(', ')}</dd></div>)}
            </dl>
            {record.notes && <p className="pre">{record.notes}</p>}
            <p>{record.tags.map((t) => <span key={t} className="tag">{t}</span>)}</p>
          </section>
          {entity === 'leads' && <section className="card">
            <h2>Lead score: {record.score}</h2>
            <p className="muted">Fixed rules you can change in Settings. No AI is involved.</p>
            <ul className="plain">{record.score_detail?.map((r) => <li key={r.rule}><span>{r.rule}</span><strong>{r.points > 0 ? '+' : ''}{r.points}</strong></li>)}</ul>
            {!record.score_detail?.length && <p className="muted">No rule matches yet.</p>}
          </section>}
          {contacts && <section className="card"><h2>Contacts</h2><ul className="plain">{contacts.map((c) => <li key={c.id}><a href={`#/contacts/${c.id}`}>{c.name}</a><span className="muted">{c.job_title}</span></li>)}</ul></section>}
          {deals && <section className="card"><h2>Deals</h2><ul className="plain">{deals.map((d) => <li key={d.id}><a href={`#/deals/${d.id}`}>{d.title}</a><Badge status={d.status} /></li>)}</ul>{!deals.length && <p className="muted">No deals yet.</p>}</section>}
          {history && <section className="card"><h2>Stage history</h2><ul className="plain">{history.map((h) => <li key={h.id}><span>{h.from_stage ? `${h.from_stage} → ` : ''}{h.to_stage}</span><span className="muted">{when(h.created_at)}</span></li>)}</ul></section>}
        </div>
        <div>
          <section className="card">
            <h2>Tasks and follow-ups</h2>
            <TaskList tasks={tasks} onChange={state.reload} preset={{ subject_type: config.type, subject_id: record.id }} />
          </section>
          <section className="card">
            <h2>Notes</h2>
            {can.write && <form onSubmit={addNote}><textarea aria-label="New note" rows="3" required value={note} onChange={(e) => setNote(e.target.value)} /><button>Add note</button></form>}
            {notes.map((n) => <Entry key={n.id} item={n} />)}
          </section>
          <section className="card"><h2>Timeline</h2>{activities.map((a) => <Entry key={a.id} item={a} />)}</section>
        </div>
      </div>
    </Page>
  );
}

function Entry({ item }) {
  const { members } = useApp();
  return (<div className="entry"><p className="pre">{item.body}</p><small className="muted">{members.find((m) => m.user_id === item.user_id)?.name ?? 'System'} · {when(item.created_at)}</small></div>);
}
