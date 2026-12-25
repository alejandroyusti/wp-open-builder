// Makes the ZIP of a version and signs it. It publishes nothing: at the end it says what to upload.
//
//   npm run release:keys -- <folder outside the project>   Once in the life of the project.
//   npm run release -- <private key>                       For each version.
//
// The private keys never go in the repository, in a chat or in a server.
import { createHash, createPrivateKey, createPublicKey, generateKeyPairSync, sign } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, isAbsolute, join, relative, resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';
import { crc32, deflateRawSync } from 'node:zlib';

const ROOT = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const REPO = 'https://github.com/alejandroyusti/wp-open-builder';
const PARTS = [ 'wp-open-builder.php', 'uninstall.php', 'LICENSE', 'README.md', 'assets', 'dist', 'elements', 'languages', 'library', 'src', 'templates', 'vendor-prefixed' ];
const fail = ( text ) => {
	console.error( text );
	process.exit( 1 );
};

/** Asks for the passphrase without showing it. */
function passphrase( question ) {
	return new Promise( ( done ) => {
		const input = createInterface( { input: process.stdin, output: process.stdout, terminal: process.stdin.isTTY } );
		if ( process.stdin.isTTY ) {
			process.stdout.write( question );
			input._writeToOutput = () => {};
		}
		input.question( '', ( answer ) => {
			input.close();
			process.stdout.write( '\n' );
			done( answer );
		} );
	} );
}

/** The 32 bytes of a public key, as the plugin keeps them. */
const raw = ( key ) => key.export( { type: 'spki', format: 'der' } ).subarray( -32 ).toString( 'base64' );

async function keys( folder ) {
	const from = folder ? relative( ROOT, resolve( folder ) ) : '';
	if ( ! from.startsWith( '..' ) && ! isAbsolute( from ) ) {
		fail( 'Choose a folder outside the project, for example one that only you can open.' );
	}
	const secret = await passphrase( 'Write a passphrase of at least 12 characters (it is not shown): ' );
	if ( secret.length < 12 ) {
		fail( 'The passphrase is too short.' );
	}
	mkdirSync( folder, { recursive: true } );
	const lines = [];
	for ( const name of [ 'main', 'spare' ] ) {
		const file = join( folder, `wob-${ name }.pem` );
		if ( existsSync( file ) ) {
			fail( `${ file } already exists. It was not touched.` );
		}
		const pair = generateKeyPairSync( 'ed25519' );
		writeFileSync( file, pair.privateKey.export( { type: 'pkcs8', format: 'pem', cipher: 'aes-256-cbc', passphrase: secret } ), { mode: 0o600 } );
		lines.push( `\t\t'${ raw( pair.publicKey ) }', // ${ name }` );
	}
	console.log( `The private keys are in ${ resolve( folder ) }. Keep a copy of the spare one in another place.\n\nThese are the public ones. Put them in KEYS, in src/Updater.php:\n\n${ lines.join( '\n' ) }` );
}

/** Every file of the plugin, always in the same order. */
function files( path ) {
	const full = join( ROOT, path );
	return statSync( full ).isDirectory() ? readdirSync( full ).sort().filter( ( name ) => ! name.startsWith( '.' ) && ! /\.(pot|po|ts|map)$|^element-texts\.php$/.test( name ) ).flatMap( ( name ) => files( `${ path }/${ name }` ) ) : [ path ];
}

/** A ZIP that comes out the same every time, so anyone can check that it was made from this code. */
function zip( entries ) {
	const parts = [];
	const index = [];
	let offset = 0;
	const date = ( 46 << 9 ) | ( 1 << 5 ) | 1;
	for ( const [ name, data ] of entries ) {
		const title = Buffer.from( name );
		const small = deflateRawSync( data, { level: 9 } );
		const common = Buffer.alloc( 26 );
		common.writeUInt16LE( 20, 0 );
		common.writeUInt16LE( 0x800, 2 );
		common.writeUInt16LE( 8, 4 );
		common.writeUInt16LE( 0, 6 );
		common.writeUInt16LE( date, 8 );
		common.writeUInt32LE( crc32( data ), 10 );
		common.writeUInt32LE( small.length, 14 );
		common.writeUInt32LE( data.length, 18 );
		common.writeUInt16LE( title.length, 22 );
		parts.push( Buffer.from( 'PK\x03\x04', 'latin1' ), common, title, small );
		const tail = Buffer.alloc( 14 );
		tail.writeUInt32LE( ( 0o100644 << 16 ) >>> 0, 6 );
		tail.writeUInt32LE( offset, 10 );
		index.push( Buffer.from( 'PK\x01\x02\x14\x03', 'latin1' ), common, tail, title );
		offset += 30 + title.length + small.length;
	}
	const list = Buffer.concat( index );
	const end = Buffer.alloc( 18 );
	end.writeUInt16LE( entries.length, 4 );
	end.writeUInt16LE( entries.length, 6 );
	end.writeUInt32LE( list.length, 8 );
	end.writeUInt32LE( offset, 12 );
	return Buffer.concat( [ ...parts, list, Buffer.from( 'PK\x05\x06', 'latin1' ), end ] );
}

async function release( keyFile, options ) {
	const main = readFileSync( join( ROOT, 'wp-open-builder.php' ), 'utf8' );
	const header = ( name ) => main.match( new RegExp( `^ \\* ${ name }: +(.+)$`, 'm' ) )?.[ 1 ].trim() ?? fail( `The header "${ name }" is missing.` );
	const version = options.version ?? header( 'Version' );
	for ( const needed of [ 'vendor-prefixed/autoload.php', 'dist/editor.js', 'dist/admin.js', 'languages/wp-open-builder-es_ES.l10n.php' ] ) {
		if ( ! existsSync( join( ROOT, needed ) ) ) {
			fail( `${ needed } is missing. Run first: npm run composer install, npm run build and npm run i18n.` );
		}
	}
	if ( ! keyFile ) {
		fail( 'Say where the private key is: npm run release -- <file>' );
	}
	const key = createPrivateKey( { key: readFileSync( keyFile ), passphrase: await passphrase( 'Passphrase of the key: ' ) } );
	const own = raw( createPublicKey( key ) );
	if ( ! options.trial && ! readFileSync( join( ROOT, 'src/Updater.php' ), 'utf8' ).includes( own ) ) {
		fail( 'That key is not one of the public ones in src/Updater.php: no site would accept this version.' );
	}
	const entries = PARTS.flatMap( files ).map( ( path ) => [ `wp-open-builder/${ path }`, readFileSync( join( ROOT, path ) ) ] );
	if ( options.version ) {
		entries[ 0 ][ 1 ] = Buffer.from( main.replace( /^( \* Version: +).+$/m, `$1${ version }` ) );
	}
	const data = zip( entries );
	const info = {
		version,
		requires: header( 'Requires at least' ),
		requires_php: header( 'Requires PHP' ),
		package: options.package ?? `${ REPO }/releases/download/v${ version }/wp-open-builder.zip`,
		sha256: createHash( 'sha256' ).update( data ).digest( 'hex' ),
	};
	const message = [ 'wp-open-builder', ...Object.values( info ) ].join( '\n' );
	info.signature = sign( null, Buffer.from( message ), key ).toString( 'base64' );
	info.tested = options.tested ?? '';
	info.notes = options.notes ? readFileSync( options.notes, 'utf8' ) : '';
	const out = resolve( options.out ?? join( ROOT, 'release' ) );
	mkdirSync( out, { recursive: true } );
	writeFileSync( join( out, 'wp-open-builder.zip' ), data );
	writeFileSync( join( out, 'update.json' ), JSON.stringify( info, null, '\t' ) + '\n' );
	console.log( `Version ${ version }: ${ entries.length } files, ${ ( data.length / 1048576 ).toFixed( 1 ) } MB\nsha256 ${ info.sha256 }\n\nBoth files are in ${ out }. To publish them, create the release v${ version } on GitHub and attach the two.` );
}

const [ command, ...rest ] = process.argv.slice( 2 );
const options = Object.fromEntries( rest.filter( ( one ) => one.startsWith( '--' ) ).map( ( one ) => one.slice( 2 ).split( /=(.*)/s ) ).map( ( [ name, value ] ) => [ name, value ?? true ] ) );
const plain = rest.filter( ( one ) => ! one.startsWith( '--' ) );
await ( command === 'keys' ? keys( plain[ 0 ] ) : release( plain[ 0 ], options ) );
