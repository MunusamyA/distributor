/* Automobile ERP: local-only ESC/POS print transport. No direct calls to Hostinger's printer. */
(function (window) {
  'use strict';
  const PREFIX = 'autoERP.thermal.';
  const isThermal = paper => paper === 'T58' || paper === 'T80';
  const platform = () => 'windows';
  const platformName = () => platform() === 'android' ? 'Android local print service' : 'Windows .NET Universal Print Agent';
  const port = () => {
    const n = Number(window.localStorage.getItem(PREFIX + 'port') || 17892);
    if (!Number.isInteger(n) || n < 17891 || n > 17920)
      throw new Error('Invalid local print port. Configure it under Settings → Invoice Templates.');
    return n;
  };
  // Deliberately no LAN or remote URL. 127.0.0.1 means the CURRENT device.
  const origin = () => 'http://127.0.0.1:' + port();
  const target = () => {
    const printerId = String(window.localStorage.getItem(PREFIX + 'printerId') || '').trim();
    const printerName = String(window.localStorage.getItem(PREFIX + 'printer') || '').trim();
    if (!printerId && !printerName)
      throw new Error('Choose a thermal printer in Settings → Invoice Templates → Load Printers.');
    return {printerType:'auto', autoResolve:true, printerName, ...(printerId ? {printerId} : {})};
  };
  const serviceHint = () => platform() === 'android'
    ? 'Open the Android print-service app on THIS Android device and check its localhost port.'
    : 'Start Universal Print Agent (.NET) on THIS Windows PC and check its localhost port.';
  async function request(path, options = {}, maxWait = 15000, uncertain = false) {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), maxWait);
    let serverReached = false;
    try {
      // A secure Hostinger page can talk to its OWN localhost only when the local
      // service handles OPTIONS/CORS and browser Private Network Access rules.
      const response = await fetch(origin() + path, {
        cache:'no-store', mode:'cors', targetAddressSpace:'loopback',
        ...options, signal: ctrl.signal
      });
      serverReached = true;
      const json = await response.json().catch(() => ({}));
      if (!response.ok || json.success !== true)
        throw new Error(json.message || `Local printer service returned HTTP ${response.status}.`);
      return json;
    } catch (e) {
      if (uncertain) {
        throw new Error('Print result is uncertain. Check the receipt BEFORE trying again, to avoid a duplicate. ' + (e.message || String(e)));
      }
      if (serverReached) throw e;
      throw new Error('Cannot connect to ' + platformName() + '. ' + serviceHint() + ' ' + (e.message || String(e)));
    } finally { clearTimeout(timer); }
  }
  async function health() { return request('/api/health', {}, 7500); }
  async function devices() { return request('/api/devices', {}, 12000); }
  async function send(commands, paper, copies = 1, reference = 'autoerp') {
    if (!isThermal(paper)) throw new Error('Select 58mm or 80mm thermal paper.');
    if (!Array.isArray(commands) || commands.length === 0) throw new Error('No thermal receipt commands available.');
    const printTarget = target();
    const quantity = Math.max(1, Math.min(5, Math.floor(Number(copies) || 1)));
    const width = paper === 'T58' ? 58 : 80;
    // Generate a unique ID per copy. Do NOT automatically retry uncertain jobs.
    const batch = 'autoerp-' + String(reference).replace(/[^a-zA-Z0-9_-]/g,'').slice(0,40) + '-' + Date.now();
    for (let i = 0; i < quantity; i++) {
      const payload = {...printTarget, paperWidthMm:width, jobId:batch+'-'+i, commands};
      await request('/api/print', { method:'POST', headers:{'Content-Type':'application/json'},
        body:JSON.stringify(payload)}, 35000, true);
    }
    return {success:true, copies:quantity, printer:printTarget.printerName||printTarget.printerId};
  }
  let printing = false;
  async function printSaved(ref, paper) {
    if(printing) throw new Error('A thermal print is already in progress.');
    if (typeof ref !== 'string' || !ref.startsWith('r1.')) throw new Error('A saved invoice reference is required.');
    if (!isThermal(paper)) throw new Error('Select thermal paper.');
    printing=true;
    try {
      target();
      const response = await window.App.api('sales-print.php',{method:'POST',body:{ref,paper_size:paper,paper_orientation:'P',print_mode:'commands'}});
      const data=response?.data||{};
      return await send(data.commands,paper,data.copies,'sales');
    } finally {printing=false;}
  }
  window.AutoLocalThermal = Object.freeze({isThermal, platform, platformName, port, origin, target, health, devices, send, printSaved});
})(window);
