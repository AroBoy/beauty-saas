import test from 'node:test';
import assert from 'node:assert/strict';
import {problem} from '../resources/js/messages.js';

test('validation only shows readable field errors once', async () => {
    const message = 'Wybierz klienta z listy.';
    const result = await problem(Response.json({message:'debug', errors:{
        client_id:[message, message], worker_id:['The worker id field is required.'],
    }}, {status:422}));
    assert.equal(result, message);
});

test('server errors and malformed responses stay out of the interface', async () => {
    for (const status of [422, 500, 503]) {
        const message = await problem(new Response('<html>SQLSTATE stack trace</html>', {status}));
        assert.match(message, /Sprawdź/);
        assert.doesNotMatch(message, /SQLSTATE|html|stack trace|422|500|503/);
    }
});

test('session expiry and network loss give different instructions', async () => {
    assert.match(await problem(new Response(null,{status:419})), /Zaloguj/);
    assert.match(await problem(null), /Sprawdź kalendarz/);
});
