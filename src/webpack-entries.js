const fs = require('fs');
const path = require('path');

// Helper to get all non-underscore SCSS files in src/scss
function getScssEntries() {
    const scssDir = path.resolve(__dirname, 'scss');
    const files = fs.readdirSync(scssDir);
    const entries = {};
    files.forEach(file => {
        if (
            file.endsWith('.scss') &&
            !file.startsWith('_')
        ) {
            const name = path.basename(file, '.scss');
            entries[name] = `./src/scss/${file}`;
        }
    });
    return entries;
}

module.exports = {
    scss: getScssEntries(),
    js: {
        main: "./src/js/main.js",
        sync: "./src/js/sync.js",
        generation: "./src/js/generation.js",
    },
};
