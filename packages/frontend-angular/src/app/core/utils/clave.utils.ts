export function generateClaveOptions(fullName: string): string[] {
  const parts = fullName.trim().split(/\s+/).filter(p => p.length >= 2);
  if (parts.length < 2) return [];

  const codes = parts
    .map(p => p.slice(0, 2).toUpperCase().replace(/[^A-ZÁÉÍÓÚÑÜ]/gi, '').toUpperCase())
    .filter(c => c.length === 2);

  if (codes.length < 2) return [];

  const options: string[] = [];
  for (let i = 0; i < codes.length; i++) {
    for (let j = i + 1; j < codes.length; j++) {
      options.push(codes[i] + codes[j]);
    }
  }
  return [...new Set(options)];
}
