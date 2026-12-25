import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { Page, State, useLoad, when } from './ui';

export function Search({ initial }) {
  const [q, setQ] = useState(initial);
  const state = useLoad(() => api(`search?q=${encodeURIComponent(q)}`), [q]);
  return (
    <Page title="Search">
      <input type="search" aria-label="Search everything" autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Type at least 2 characters" />
      <State state={state}>{state.data && Object.entries(state.data).map(([group, rows]) => rows.length > 0 && (
        <section className="card" key={group}><h2>{group[0].toUpperCase() + group.slice(1)}</h2>
          <ul className="plain">{rows.map((r) => <li key={r.id}><a href={group === 'tasks' ? '#/tasks' : `#/${group}/${r.id}`}>{r.name ?? r.title}</a><span className="muted">{r.email ?? r.status}</span></li>)}</ul>
        </section>
      ))}{q.length >= 2 && state.data && !Object.values(state.data).some((r) => r.length) && <p className="empty">Nothing found.</p>}</State>
    </Page>
  );
}

export function Notifications() {
  const { refreshUnread } = useApp();
  const state = useLoad(() => api('notifications'), []);
  const markAll = async () => { await api('notifications/read', { method: 'POST', body: {} }); state.reload(); refreshUnread(); };
  return (
    <Page title="Notifications" actions={<button onClick={markAll}>Mark all read</button>}>
      <State state={state} empty={{ when: (d) => !d.items.length, text: 'No notifications.' }}>
        <ul className="plain card">{state.data?.items.map((n) => <li key={n.id} className={n.read_at ? 'muted' : ''}><a href={n.link}>{n.title}</a><span className="muted">{when(n.created_at)}</span></li>)}</ul>
      </State>
    </Page>
  );
}
