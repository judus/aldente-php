# Sockets, objects and previews

Scalars are string, bool, int and float. Match types explicitly. Check assignableTo on the output using describe_node. Controls and inputs share one namespace. Use getString, getInt, getFloat, getBool or getObject and isConnected on the execution context.

For a host Person implementing UserInterface, import both classes. Declare new Output('person', Person::class, preview: static fn (Person $p): string => $p->displayName()). Return ['person' => $person]. The receiver declares new Input('user', UserInterface::class) and reads $context->getObject('user', UserInterface::class). Both types must be autoloadable by the host and PHP CLI.

The cable preserves object identity. The optional preview returns safe UTF-8 text for presentation. Omit sensitive properties. For remote execution expose a scalar identifier and resolve the object inside an authorized application node.
