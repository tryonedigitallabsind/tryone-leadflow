import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { inZone, label, monthGrid, query } from './format';
import { RecordForm } from './forms';
import { Page, State, useAction, useLoad } from './ui';

export function TaskList({ tasks, onChange, preset }) {
  const { can, members, zone } = useApp();
  const [form, setForm] = useState(null); // null closed, {} new, task to edit
  const { run, view } = useAction();
  const toggle = async (t) => { if (await run(() => api(`tasks/${t.id}`, { method: 'PUT', body: { status: t.status === 'completed' ? 'open' : 'completed' } }))) onChange(); };
  const remove = async (t) => { if (window.confirm(`Delete "${t.title}"?`) && await run(() => api(`tasks/${t.id}`, { method: 'DELETE' }))) onChange(); };
  const editable = (t) => can.manage || (can.write && (!t.owner_id || t.owner_id === can.userId));
  const overdue = (t) => t.status === 'open' && t.due_at && new Date(t.due_at) < new Date();

  return (
    <>
      {can.write && !form && <button onClick={() => setForm({})}>Add task</button>}
      {form && <RecordForm type="task" record={form.id ? form : undefined} preset={form.id ? undefined : preset} onCancel={() => setForm(null)} onSaved={() => { setForm(null); onChange(); }} />}
      {view}
      <ul className="plain tasks">
        {tasks.map((t) => (
          <li key={t.id} className={t.status}>
            <label className="check"><input type="checkbox" checked={t.status === 'completed'} disabled={!editable(t)} onChange={() => toggle(t)} aria-label={`Complete ${t.title}`} /> <span>{t.title}</span></label>
            <span className="muted">
              {label(t.type)} · {t.due_at ? inZone(t.due_at, zone).replace('T', ' ') : 'no due date'} · {members.find((m) => m.user_id === t.owner_id)?.name ?? 'Unassigned'}
              {t.recurrence !== 'none' && ` · ${t.recurrence}`}
            </span>
            {overdue(t) && <span className="badge lost">overdue</span>}
            <span className={`badge ${t.priority}`}>{t.priority}</span>
            {editable(t) && <><button className="link" onClick={() => setForm(t)}>Edit</button><button className="link" onClick={() => remove(t)}>Delete</button></>}
          </li>
        ))}
      </ul>
      {!tasks.length && <p className="muted">No tasks here.</p>}
    </>
  );
}

function Calendar() {
  const { zone } = useApp();
  const today = inZone(new Date().toISOString(), zone).slice(0, 10);
  const [month, setMonth] = useState({ year: Number(today.slice(0, 4)), month: Number(today.slice(5, 7)) - 1 });
  const weeks = monthGrid(month.year, month.month);
  const state = useLoad(() => api(`tasks?${query({ from: weeks[0][0], to: weeks.at(-1)[6], per_page: 200 })}`), [month]);
  const move = (step) => { const d = new Date(Date.UTC(month.year, month.month + step, 1)); setMonth({ year: d.getUTCFullYear(), month: d.getUTCMonth() }); };
  const byDay = {};
  for (const t of state.data?.data ?? []) (byDay[inZone(t.due_at, zone).slice(0, 10)] ??= []).push(t);

  return (
    <>
      <div className="row"><button onClick={() => move(-1)}>Previous month</button><h2>{new Date(Date.UTC(month.year, month.month, 1)).toLocaleString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' })}</h2><button onClick={() => move(1)}>Next month</button></div>
      <div className="scroll"><table className="calendar">
        <thead><tr>{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => <th key={d}>{d}</th>)}</tr></thead>
        <tbody>{weeks.map((w) => <tr key={w[0]}>{w.map((day) => (
          <td key={day} className={`${Number(day.slice(5, 7)) - 1 !== month.month ? 'dim' : ''} ${day === today ? 'today' : ''}`}>
            <b>{Number(day.slice(8))}</b>
            {byDay[day]?.map((t) => <div key={t.id} className={`event ${t.status}`} title={t.title}>{t.title}</div>)}
          </td>
        ))}</tr>)}</tbody>
      </table></div>
    </>
  );
}

export default function Tasks() {
  const [tab, setTab] = useState('open');
  const { can } = useApp();
  const [mine, setMine] = useState(false);
  const params = { open: { status: 'open' }, overdue: { due: 'overdue' }, upcoming: { due: 'upcoming' }, completed: { status: 'completed' } }[tab] ?? {};
  const state = useLoad(() => api(`tasks?${query({ ...params, owner_id: mine ? can.userId : '', per_page: 200 })}`), [tab, mine]);

  return (
    <Page title="Tasks" actions={<label className="check"><input type="checkbox" checked={mine} onChange={(e) => setMine(e.target.checked)} /> Only mine</label>}>
      <div className="row tabs">{['open', 'overdue', 'upcoming', 'completed', 'calendar'].map((t) => <button key={t} aria-pressed={tab === t} onClick={() => setTab(t)}>{label(t)}</button>)}</div>
      {tab === 'calendar' ? <Calendar /> : <State state={state}>{state.data && <TaskList tasks={state.data.data} onChange={state.reload} />}</State>}
    </Page>
  );
}
