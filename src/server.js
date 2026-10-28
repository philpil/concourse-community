import { createApp } from './app.js';
const app = createApp();
const argument = name => { const index=process.argv.lastIndexOf(name); return index<0?undefined:process.argv[index+1]; };
const host = argument('--host') || process.env.HOST || '127.0.0.1';
const port = Number(argument('--port') || process.env.PORT || 3000);
app.server.listen(port,host,() => console.log(`Concourse Community listening on http://${host}:${port}`));
for (const signal of ['SIGINT','SIGTERM']) process.on(signal,async () => { await app.close(); process.exit(0); });
