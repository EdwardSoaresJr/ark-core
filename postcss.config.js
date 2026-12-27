import tailwindcss from 'tailwindcss';
import autoprefixer from 'autoprefixer';
import scopeDocumentSurface from './resources/css/postcss-scope-document-surface.js';

export default {
    plugins: [
        tailwindcss(),
        autoprefixer(),
        scopeDocumentSurface({ entry: 'resources/css/document.css' }),
    ],
};
