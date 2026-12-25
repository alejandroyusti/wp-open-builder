export type Device = 'base' | 'tablet' | 'mobile';
export type State = 'default' | 'hover' | 'focus' | 'active' | 'current';
export type Rules = Record< string, string >;
export type Styles = Partial< Record< Device, Partial< Record< State, Rules > > > >;
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- Each element decides the shape of its attributes.
export type Attrs = Record< string, any >;
export type Node = { type: string; id: string; attrs: Attrs; children: Node[] };
export type Sample = { type: string; id?: string; attrs?: Attrs; children?: Sample[] };
export type Issue = { code: string; element?: string; detail?: string };

export type Option = [ string, string ];
export type Control = {
	name: string;
	type: string;
	label: string;
	options?: Option[];
	fields?: Control[];
	min?: number;
	max?: number;
	block?: boolean;
	design?: boolean;
	media?: string;
	only?: string;
};
export type Definition = {
	name: string;
	title: string;
	description: string;
	icon: string;
	group: string;
	container: boolean;
	accepts: string[] | null;
	parent: string[] | null;
	hidden: boolean;
	controls: Control[];
	design: { property: string; type: string; label: string; min?: number; max?: number }[];
	defaults: Attrs;
	parts: Record< string, string >;
	template: Attrs;
	children: Sample[];
	variants: { title: string; icon: string; attrs?: Attrs; children?: Sample[] }[];
	baseCss: string;
	available: boolean;
};

export type SharedClass = { id: string; label: string; rev?: string; styles?: Styles; parts?: Record< string, Styles >; css?: string };
export type Variable = { id: string; label: string; value: string; family?: string; files?: unknown[] };
export type Collection = { id: string; label: string; rev?: string; items: Variable[] };
export type Choice = { value: string | number; label: string; id?: number };

export type Fields = { title: string; slug: string; excerpt: string; status: string; date: string; thumbnail: number };
export type Document = Fields & {
	id: number;
	type: string;
	url: string;
	rev: string;
	settings: Attrs;
	nodes: Node[];
};

export type Data = {
	document: Document;
	isNew: boolean;
	autosave: { revision: number; date: string } | null;
	lockedBy: string;
	takeUrl: string;
	mode: 'full' | 'content' | 'none';
	canDesign: boolean;
	canPublish: boolean;
	canHtml: boolean;
	own: boolean;
	elements: Definition[];
	design: { variables: Collection[]; classes: SharedClass[]; breakpoints: { tablet: number; mobile: number } };
	sources: Record< string, { label: string; group: string; type: string; key: string } >;
	conditions: string[];
	triggers: string[];
	actions: string[];
	entrances: Record< string, string >;
	lists: Record< string, Choice[] >;
	safe: boolean;
	frame: string;
	safeUrl: string;
	exit: string;
	admin: string;
	rest: string;
	nonce: string;
	icons: string;
	texts: Record< string, string >;
	reads: string[];
};

declare global {
	interface Window {
		wobData: Data;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any -- The media library and the heartbeat of WordPress have no types.
		wp: any;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		jQuery: any;
	}
}
