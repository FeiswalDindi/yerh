import { downloadBlob } from './downloadBlob';

export function downloadCsv(name: string, rows: (string | number)[][]) {
  const content = rows
    .map((row) =>
      row
        .map((value) => {
          let cell = String(value);
          if (typeof value === 'string' && /^[\u0000-\u0020]*[=+@-]|^[\t\r\n]/.test(cell))
            cell = "'" + cell;
          return '"' + cell.replaceAll('"', '""') + '"';
        })
        .join(','),
    )
    .join('\r\n');
  downloadBlob(name, new Blob(['\uFEFF', content], { type: 'text/csv;charset=utf-8' }));
}
