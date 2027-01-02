import fs from 'node:fs';
import { PNG } from 'pngjs';

const aPath = process.argv[2];
const bPath = process.argv[3];
const a = PNG.sync.read(fs.readFileSync(aPath));
const b = PNG.sync.read(fs.readFileSync(bPath));
if (a.width !== b.width || a.height !== b.height) {
  console.log(JSON.stringify({ error: 'size', a: [a.width, a.height], b: [b.width, b.height] }));
  process.exit(1);
}
let diffs = 0;
let minX = a.width, minY = a.height, maxX = 0, maxY = 0;
for (let y = 0; y < a.height; y++) {
  for (let x = 0; x < a.width; x++) {
    const i = (a.width * y + x) << 2;
    if (a.data[i] !== b.data[i] || a.data[i + 1] !== b.data[i + 1] || a.data[i + 2] !== b.data[i + 2] || a.data[i + 3] !== b.data[i + 3]) {
      diffs++;
      if (x < minX) minX = x;
      if (y < minY) minY = y;
      if (x > maxX) maxX = x;
      if (y > maxY) maxY = y;
    }
  }
}
console.log(JSON.stringify({ diffs, box: diffs ? { minX, minY, maxX, maxY } : null, size: [a.width, a.height] }));
