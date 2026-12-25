import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { money } from './format';
import { RecordForm } from './forms';
import { go, Page, State, useAction, useLoad } from './ui';

export default function Board() {
  const { pipelines, currency, can, members } = useApp();
  const [id, setId] = useState(pipelines[0]?.id);
  const [adding, setAdding] = useState(false);
  const [dragged, setDragged] = useState(null);
  const state = useLoad(() => api(`pipelines/${id}/board`), [id]);
  const { run, view } = useAction();
  const editable = (d) => can.manage || (can.write && (!d.owner_id || d.owner_id === can.userId));

  const move = async (deal, stage) => {
    if (!deal || deal.stage_id === stage.id) return;
    const body = { stage_id: stage.id };
    if (stage.type === 'lost') {
      const reason = window.prompt('Why was this deal lost?');
      if (!reason) return;
      body.lost_reason = reason;
    }
    await run(() => api(`deals/${deal.id}`, { method: 'PUT', body }));
    state.reload();
  };

  return (
    <Page title="Pipeline" actions={<>
      <select aria-label="Pipeline" value={id} onChange={(e) => setId(Number(e.target.value))}>{pipelines.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
      <a className="button" href="#/deals">List view</a>
      {can.write && <button className="primary" onClick={() => setAdding(!adding)}>New deal</button>}
    </>}>
      {adding && <RecordForm type="deal" preset={{ stage_id: pipelines.find((p) => p.id === id).stages[0].id }} onCancel={() => setAdding(false)} onSaved={(d) => go(`/deals/${d.id}`)} />}
      {view}
      <State state={state}>{state.data && <>
        <p className="muted">Open value <strong>{money(state.data.open_value, currency)}</strong> · Weighted value <strong>{money(state.data.weighted_value, currency)}</strong> (value × probability)</p>
        <div className="board">
          {state.data.pipeline.stages.map((stage) => {
            const deals = state.data.deals.filter((d) => d.stage_id === stage.id);
            return (
              <section key={stage.id} className={`lane ${stage.type}`} aria-label={stage.name} onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); move(dragged, stage); setDragged(null); }}>
                <h2>{stage.name} <span className="muted">{deals.length}</span></h2>
                <p className="muted">{money(deals.reduce((s, d) => s + d.value, 0), currency)}</p>
                {deals.map((d) => (
                  <article key={d.id} className="deal" draggable={editable(d)} onDragStart={() => setDragged(d)}>
                    <a href={`#/deals/${d.id}`} draggable={false}>{d.title}</a>
                    <strong>{money(d.value, currency)}</strong>
                    <span className="muted">{d.company?.name ?? d.contact?.name ?? ''}</span>
                    <span className="muted">{members.find((m) => m.user_id === d.owner_id)?.name ?? 'Unassigned'} · {d.probability}%</span>
                    {editable(d) && <select aria-label={`Move ${d.title}`} value={d.stage_id} onChange={(e) => move(d, state.data.pipeline.stages.find((s) => s.id === Number(e.target.value)))}>
                      {state.data.pipeline.stages.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </select>}
                  </article>
                ))}
              </section>
            );
          })}
        </div>
      </>}</State>
    </Page>
  );
}
