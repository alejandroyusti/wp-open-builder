// Stops keys and personal data before they reach this public repository.
// Runs before each commit (see .githooks) and again on GitHub.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const git = ( ...args ) => execFileSync( 'git', args, { encoding: 'utf8', maxBuffer: 1e9 } );
// The last two are GitHub's own commits and the placeholder in translation templates.
const allowedEmail = /@(users\.noreply\.github\.com|example\.(com|org|test)|anthropic\.com)$|^noreply@github\.com$|^LL@li\.org$/i;
const rules = [
	[ 'private key', /-----BEGIN [A-Z ]*PRIVATE KEY-----/ ],
	[ 'access token', /\b(gh[pousr]_\w{30,}|github_pat_\w{30,}|sk-[\w-]{20,}|AKIA[0-9A-Z]{16}|xox[abpr]-[\w-]{10,})/ ],
	[ 'password in a URL', /\b[a-z][a-z+]*:\/\/[^\s/:@]+:[^\s/@]+@/ ],
	[ 'path of a personal computer', /\b[A-Z]:[\\/]+Users[\\/]|\/(home|Users)\/(?!runner\b)\w+\// ],
];
const problems = [];

// Lock files and the license carry public addresses of other projects.
const files = git( 'ls-files', '-z' ).split( '\0' ).filter( ( f ) => f && ! /(-lock\.json|\.lock|LICENSE)$/.test( f ) );
for ( const file of files ) {
	readFileSync( file, 'utf8' ).split( '\n' ).forEach( ( line, i ) => {
		for ( const [ name, rule ] of rules ) {
			if ( rule.test( line ) ) {
				problems.push( `${ file }:${ i + 1 } ${ name }` );
			}
		}
		for ( const [ email ] of line.matchAll( /[\w.+-]+@[\w-]+(\.[\w-]+)*\.[a-z]{2,}/gi ) ) {
			if ( ! allowedEmail.test( email ) ) {
				problems.push( `${ file }:${ i + 1 } email address` );
			}
		}
	} );
}

const authors = process.env.CI
	? git( 'log', '--format=%ae%n%ce' )
	: git( 'var', 'GIT_AUTHOR_IDENT' ).match( /<(.*)>/ )?.[ 1 ] ?? '';
for ( const email of new Set( authors.split( '\n' ).filter( Boolean ) ) ) {
	if ( ! allowedEmail.test( email ) ) {
		problems.push( 'a commit uses a real email address: use the noreply address from GitHub' );
	}
}

if ( problems.length ) {
	console.error( `Private data found:\n${ problems.join( '\n' ) }` );
	process.exit( 1 );
}
console.log( `No private data in ${ files.length } files.` );
