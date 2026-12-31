import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Built files have a hash in their name, so browsers may keep them for a year. Written into public/build on every
// build; the site's own public/.htaccess (with the PHP lines cPanel adds) is never touched.
const longCache = {
    name: 'dj-long-cache',
    generateBundle() {
        this.emitFile({
            type: 'asset',
            fileName: '.htaccess',
            source: `<IfModule mod_headers.c>
    <FilesMatch "\\.(css|js|woff2)$">
        Header set Cache-Control "public, max-age=31536000, immutable"
    </FilesMatch>
</IfModule>
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/css application/javascript text/javascript
</IfModule>
`,
        });
    },
};

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/refine.css', 'resources/css/site.css', 'resources/css/docs.css', 'resources/css/admin.css', 'resources/css/admin-theme.css', 'resources/css/app-theme.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
        longCache,
    ],
});
