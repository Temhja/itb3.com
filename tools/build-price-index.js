// Writes data/price-index.json: every orderable combination and its total, from assets/js/price-calc.js.
// api/order.php checks each order against it. Run after any change to price-calc.js:
//   node tools/build-price-index.js
const fs = require('fs'), path = require('path');
const root = path.join(__dirname, '..');
const PriceCalc = require(path.join(root, 'assets/js/price-calc.js'));
const index = PriceCalc.buildIndex();
fs.writeFileSync(path.join(root, 'data/price-index.json'), JSON.stringify({ index }));
const n = Object.values(index).reduce((s, r) => s + Object.keys(r).length, 0);
console.log(`price-index.json: ${Object.keys(index).length} products, ${n} combinations`);
