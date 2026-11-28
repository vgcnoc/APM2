const { Client } = require('ssh2');
const fs = require('fs');

const localFile = process.argv[2];
if (!localFile || !fs.existsSync(localFile)) {
  console.error("Please provide a valid php file");
  process.exit(1);
}

const phpCode = fs.readFileSync(localFile, 'utf8');
const base64Code = Buffer.from(phpCode).toString('base64');

const conn = new Client();
const script = `
cd /var/www/APM2
echo "${base64Code}" | base64 -d | php
`;

conn.on('ready', () => {
  conn.exec(script, (err, stream) => {
    if (err) throw err;
    stream.on('close', (code, signal) => {
      conn.end();
      process.exit(code);
    }).on('data', (data) => {
      process.stdout.write(data);
    }).stderr.on('data', (data) => {
      process.stderr.write(data);
    });
  });
}).connect({
  host: '157.66.140.17',
  port: 22,
  username: 'root',
  password: 'viruzs123',
  readyTimeout: 30000
});
