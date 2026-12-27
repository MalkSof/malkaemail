import { defineConfig } from 'vite-plus';

// Bundles the email compiler into one file, so the server needs Node but not node_modules.
export default defineConfig({
    ssr: { noExternal: true, target: 'node' },
    build: {
        ssr: 'resources/mjml/compile.mjs',
        outDir: 'resources/mjml/dist',
        emptyOutDir: true,
        copyPublicDir: false,
        // Only needed to read configuration files that we do not use.
        rolldownOptions: {
            external: ['typescript'],
            output: { entryFileNames: 'compile.mjs' },
        },
    },
});
