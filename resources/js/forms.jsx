import { useState } from 'react';
import { api } from './api';
import { useApp } from './context';
import { inZone, label } from './format';
import { FIELDS } from './schema';
import { Field, useAction, useLoad } from './ui';

function Lookup({ entity, value, onChange }) {
  const { data } = useLoad(() => api(`${entity}?per_page=200&sort=name&direction=asc`), [entity]);
  return (
    <select value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
      <option value="">None</option>
      {data?.data.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
    </select>
  );
}

export function RecordForm({ type, record, preset, onSaved, onCancel }) {
  const { members, pipelines, customFields, zone } = useApp();
  const fields = FIELDS[type];
  const custom = customFields.filter((f) => f.entity === type);
  const initial = () => {
    const values = {};
    for (const [name, , kind] of fields) {
      let v = record?.[name] ?? preset?.[name] ?? '';
      if (kind === 'datetime-local') v = inZone(v, zone);
      if (kind === 'date') v = String(v).slice(0, 10);
      values[name] = v;
    }
    return values;
  };
  const [form, setForm] = useState(initial);
  const [extra, setExtra] = useState(record?.custom ?? {});
  const [busy, setBusy] = useState(false);
  const { run, view } = useAction();
  const set = (name, value) => setForm((f) => ({ ...f, [name]: value }));

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    const body = {};
    const before = initial();
    for (const [name] of fields) {
      // Send only what changed (or, for a new record, what was filled in).
      if (record ? String(form[name]) !== String(before[name]) : form[name] !== '') body[name] = form[name] === '' ? null : form[name];
    }
    if (preset) Object.assign(body, Object.fromEntries(Object.entries(preset).filter(([k]) => !fields.some((f) => f[0] === k))));
    if (custom.length) body.custom = Object.fromEntries(custom.map((f) => [f.key, extra[f.key] ?? null]));
    const plural = { company: 'companies' }[type] ?? `${type}s`;
    const saved = await run(() => api(record ? `${plural}/${record.id}` : plural, { method: record ? 'PUT' : 'POST', body }));
    setBusy(false);
    if (saved) onSaved(saved);
  };

  const control = ([name, text, kind = 'text', choices]) => {
    const common = { value: form[name], onChange: (e) => set(name, e.target.value) };
    if (kind === 'select') return <select {...common}>{!record && <option value="">Default</option>}{choices.map(([v]) => <option key={v} value={v}>{label(v)}</option>)}</select>;
    if (kind === 'owner') return <select {...common}><option value="">{record ? 'Unassigned' : 'Me'}</option>{members.map((m) => <option key={m.user_id} value={m.user_id}>{m.name}</option>)}</select>;
    if (kind === 'stage') return <select {...common}>{!record && <option value="">First stage</option>}{pipelines.map((p) => <optgroup key={p.id} label={p.name}>{p.stages.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</optgroup>)}</select>;
    if (kind === 'company') return <Lookup entity="companies" value={form[name]} onChange={(v) => set(name, v)} />;
    if (kind === 'contact') return <Lookup entity="contacts" value={form[name]} onChange={(v) => set(name, v)} />;
    if (kind === 'textarea') return <textarea rows="3" {...common} />;
    return <input type={kind} step={kind === 'number' ? 'any' : undefined} min={kind === 'number' ? 0 : undefined} required={name === 'name' || name === 'title'} {...common} />;
  };

  const customControl = (f) => {
    const value = extra[f.key];
    const change = (v) => setExtra({ ...extra, [f.key]: v });
    if (f.type === 'dropdown') return <select value={value ?? ''} onChange={(e) => change(e.target.value || null)}><option value="">—</option>{f.options.map((o) => <option key={o}>{o}</option>)}</select>;
    if (f.type === 'multiselect') return <select multiple value={value ?? []} onChange={(e) => change([...e.target.selectedOptions].map((o) => o.value))}>{f.options.map((o) => <option key={o}>{o}</option>)}</select>;
    if (f.type === 'boolean') return <input type="checkbox" checked={!!Number(value)} onChange={(e) => change(e.target.checked)} />;
    return <input type={f.type} value={value ?? ''} onChange={(e) => change(e.target.value || null)} />;
  };

  return (
    <form className="card form" onSubmit={submit}>
      <div className="grid">
        {fields.map((f) => <Field key={f[0]} label={f[1]}>{control(f)}</Field>)}
        {custom.map((f) => <Field key={f.key} label={f.label}>{customControl(f)}</Field>)}
      </div>
      {view}
      <div className="row"><button className="primary" disabled={busy}>Save</button>{onCancel && <button type="button" onClick={onCancel}>Cancel</button>}</div>
    </form>
  );
}
