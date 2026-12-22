// Consulta mínima al modelo configurado. Nunca imprime la clave ni URLs con ella.
(async () => {
  const key = process.env.GEMINI_API_KEY;
  const model = (process.env.GEMINI_MODEL || 'gemini-3.5-flash-lite').replace(/^models\//, '');
  if (!key || process.env.GEMINI_ENABLED !== 'true') {
    console.log(JSON.stringify({ok: false, motivo: 'Gemini no está habilitado o falta la clave', modelo: model}));
    process.exitCode = 1;
    return;
  }
  try {
    const response = await fetch('https://generativelanguage.googleapis.com/v1beta/models/' + encodeURIComponent(model) + ':generateContent', {
      method: 'POST',
      headers: {'Content-Type': 'application/json', 'x-goog-api-key': key},
      signal: AbortSignal.timeout(45000),
      body: JSON.stringify({contents: [{role: 'user', parts: [{text: 'Clasifica: me ayudas a programar una visita para mi mascota. Responde solo JSON con intent appointment y q vacio.'}]}], generationConfig: {temperature: 0, maxOutputTokens: 256, responseMimeType: 'application/json'}}),
    });
    const result = await response.json();
    const candidate = result.candidates?.[0];
    let parsed;
    try { parsed = JSON.parse(candidate?.content?.parts?.map(p => p.text || '').join('') || ''); } catch {}
    const ok = response.ok && candidate?.finishReason === 'STOP' && parsed?.intent === 'appointment';
    console.log(JSON.stringify({ok, http: response.status, modelo: model, estadoProveedor: result.error?.status,
      finalizacion: candidate?.finishReason, clasificacion: parsed?.intent, jsonValido: !!parsed}));
    if (!ok) process.exitCode = 1;
  } catch (error) {
    console.log(JSON.stringify({ok: false, modelo: model, error: error.name}));
    process.exitCode = 1;
  }
})();
