import { useState } from 'react';
import { api } from './api';
import { label } from './format';
import { Page, State, useAction, useLoad, when } from './ui';

export default function Import() {
  const [entity, setEntity] = useState('lead');
  const [preview, setPreview] = useState(null);
  const [mapping, setMapping] = useState({});
  const [duplicates, setDuplicates] = useState('skip');
  const [result, setResult] = useState(null);
  const [busy, setBusy] = useState(false);
  const { run, view } = useAction();
  const history = useLoad(() => api('imports'), [result]);

  const upload = async (e) => {
    e.preventDefault();
    const body = new FormData();
    body.append('entity', entity);
    body.append('file', e.target.elements.file.files[0]);
    setResult(null); setPreview(null);
    const data = await run(() => api('imports', { method: 'POST', body }));
    if (data) { setPreview(data); setMapping(data.mapping); }
  };
  const start = async () => {
    setBusy(true);
    const data = await run(() => api(`imports/${preview.id}/run`, { method: 'POST', body: { mapping, duplicates } }));
    setBusy(false);
    if (data) { setResult(data); setPreview(null); }
  };

  return (
    <Page title="Import CSV">
      <form className="card row" onSubmit={upload}>
        <select aria-label="Record type" value={entity} onChange={(e) => setEntity(e.target.value)}><option value="lead">Leads</option><option value="contact">Contacts</option><option value="company">Companies</option></select>
        <input type="file" name="file" accept=".csv,text/csv" required aria-label="CSV file" />
        <button className="primary">Upload and preview</button>
        <span className="muted">Up to 2 MB and 5,000 rows. The first row must hold column names.</span>
      </form>
      {view}
      {preview && <section className="card">
        <h2>Match your columns ({preview.total} rows)</h2>
        <div className="grid">{preview.fields.map((f) => (
          <label className="field" key={f}><span>{label(f)}</span>
            <select value={mapping[f] ?? ''} onChange={(e) => setMapping({ ...mapping, [f]: e.target.value === '' ? null : Number(e.target.value) })}>
              <option value="">Do not import</option>{preview.header.map((h, i) => <option key={i} value={i}>{h || `Column ${i + 1}`}</option>)}
            </select>
          </label>
        ))}</div>
        <h3>First rows</h3>
        <div className="scroll"><table><thead><tr>{preview.header.map((h, i) => <th key={i}>{h}</th>)}</tr></thead><tbody>{preview.sample.map((row, i) => <tr key={i}>{row.map((c, j) => <td key={j}>{c}</td>)}</tr>)}</tbody></table></div>
        <div className="row">
          <label className="check">Duplicates <select value={duplicates} onChange={(e) => setDuplicates(e.target.value)}><option value="skip">Skip them</option><option value="update">Update the existing record</option><option value="create">Create anyway</option></select></label>
          <button className="primary" onClick={start} disabled={busy}>{busy ? 'Importing…' : 'Import'}</button>
        </div>
      </section>}
      {result && <section className="card" role="status">
        <h2>Import finished</h2>
        <p>{result.total} rows: {result.created} created, {result.updated} updated, {result.skipped} skipped, {result.failed} failed.</p>
        {result.problems.length > 0 && <>
          <a className="button" href={`/app-api/imports/${result.id}/errors.csv`} download>Download report of skipped and failed rows</a>
          <ul className="plain">{result.problems.slice(0, 20).map((p) => <li key={p.row}><span>Row {p.row} ({p.result})</span><span>{p.reason}</span></li>)}</ul>
        </>}
      </section>}
      <section className="card"><h2>History</h2>
        <State state={history} empty={{ when: (d) => !d.length, text: 'No imports yet.' }}>
          <div className="scroll"><table><thead><tr><th>File</th><th>Type</th><th>Created</th><th>Updated</th><th>Skipped</th><th>Failed</th><th>When</th><th></th></tr></thead>
            <tbody>{history.data?.map((j) => <tr key={j.id}><td>{j.filename}</td><td>{j.entity}</td><td>{j.created}</td><td>{j.updated}</td><td>{j.skipped}</td><td>{j.failed}</td><td>{when(j.created_at)}</td>
              <td>{j.skipped + j.failed > 0 && <a href={`/app-api/imports/${j.id}/errors.csv`} download>Report</a>}</td></tr>)}</tbody></table></div>
        </State>
      </section>
    </Page>
  );
}
