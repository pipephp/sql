<?php

use Pipe\SQL;

describe("mysql connection", function () {
    beforeEach(fn () => mysql_or_skip());

    it("connects eagerly with connect()", function () {
        [$host, $user, $pass, $name] = mysql_settings();
        $db = (new SQL())->connect($host, $user, $pass, $name);

        expect($db->connected())->toBeTrue();
        expect($db->pdo())->toBeInstanceOf(PDO::class);
    });

    it("uses utf8mb4 and real prepared statements", function () {
        [$host, $user, $pass, $name] = mysql_settings();
        $db = (new SQL())->connect($host, $user, $pass, $name);

        expect((bool) $db->pdo()->getAttribute(PDO::ATTR_EMULATE_PREPARES))->toBeFalse();
        expect($db->raw("SELECT @@character_set_client")->one())->toBe("utf8mb4");
    });

    it("throws on bad credentials", function () {
        [$host, , , $name] = mysql_settings();
        (new SQL())->connect($host, "nope!", "pass", $name);
    })->throws(PDOException::class);

    it("keeps the password out of the exception trace", function () {
        [$host, , , $name] = mysql_settings();
        $secret = "S3cret-Value-XYZ";
        try {
            (new SQL())->connect($host, "nope!", $secret, $name);
        } catch (PDOException $e) {
            $all = $e->getMessage() . $e->getTraceAsString() . print_r($e->getTrace(), true);
            expect(str_contains($all, $secret))->toBeFalse();
            return;
        }
        $this->fail("No exception thrown");
    });
});

describe("lazy connection", function () {
    it("does not connect when configured", function () {
        $db = (new SQL())->configure("mysql:host=127.0.0.1;port=1;dbname=none", "u", "p");
        expect($db->connected())->toBeFalse();
    });

    it("connects on first query", function () {
        $db = (new SQL())->configure("sqlite::memory:");
        expect($db->connected())->toBeFalse();

        expect($db->raw("SELECT 1")->one())->toBe(1);
        expect($db->connected())->toBeTrue();
    });

    it("reports a missing configuration clearly", function () {
        (new SQL())->query("SELECT 1");
    })->throws(LogicException::class, "configure() or connect()");

    it("hides credentials from var_dump and print_r", function () {
        $db = (new SQL())->configure("mysql:host=h;dbname=d", "user", "S3cret-Value-XYZ");
        ob_start();
        var_dump($db);
        print_r($db);
        $dump = ob_get_clean();

        expect(str_contains($dump, "S3cret-Value-XYZ"))->toBeFalse();
        expect(str_contains($dump, "configured"))->toBeTrue();
    });
});

describe("queries (sqlite)", function () {
    it("binds positional and named parameters", function () {
        $db = sqlite();
        $db->query("INSERT INTO users (name) VALUES (?)", ["Ann"]);
        $db->query("INSERT INTO users (name) VALUES (:name)", ["name" => "Bob'); DROP TABLE users; --"]);

        expect($db->query("SELECT name FROM users WHERE id = ?", [2])->one())->toBe("Bob'); DROP TABLE users; --");
        expect($db->query("SELECT COUNT(*) FROM users")->one())->toBe(2);
    });

    it("fetches all rows as objects", function () {
        $db = sqlite();
        $db->query("INSERT INTO users (name, active) VALUES ('a', 1), ('b', 0), ('c', 1)");
        $rows = $db->query("SELECT * FROM users WHERE active = ?", [1])->all();

        expect($rows)->toHaveCount(2);
        expect($rows[0]->name)->toBe("a");
    });

    it("returns null when there is no row", function () {
        $db = sqlite();
        expect($db->query("SELECT * FROM users WHERE id = ?", [99])->first())->toBeNull();
        expect($db->query("SELECT name FROM users WHERE id = ?", [99])->one())->toBeNull();
    });

    it("reports affected rows and the last insert id", function () {
        $db = sqlite();
        $db->query("INSERT INTO users (name) VALUES ('a'), ('b')");
        expect($db->lastInsertId())->toBe("2");
        expect($db->query("UPDATE users SET active = 0")->rowCount())->toBe(2);
        expect($db->lastResult())->toBeTrue();
    });

    it("throws on SQL errors", function () {
        sqlite()->query("SELECT * FROM missing_table");
    })->throws(PDOException::class);

    it("throws a clear error when fetching before any query", function () {
        (new SQL())->configure("sqlite::memory:")->all();
    })->throws(LogicException::class, "No query has been executed yet.");
});

describe("transactions (sqlite)", function () {
    it("commits when the callback returns", function () {
        $db = sqlite();
        $result = $db->transaction(function (SQL $db) {
            $db->query("INSERT INTO users (name) VALUES (?)", ["a"]);
            return "done";
        });

        expect($result)->toBe("done");
        expect($db->inTransaction())->toBeFalse();
        expect($db->query("SELECT COUNT(*) FROM users")->one())->toBe(1);
    });

    it("rolls back and rethrows when the callback throws", function () {
        $db = sqlite();
        try {
            $db->transaction(function (SQL $db) {
                $db->query("INSERT INTO users (name) VALUES (?)", ["a"]);
                throw new RuntimeException("fail");
            });
        } catch (RuntimeException $e) {
            expect($e->getMessage())->toBe("fail");
        }

        expect($db->inTransaction())->toBeFalse();
        expect($db->query("SELECT COUNT(*) FROM users")->one())->toBe(0);
    });

    it("joins an already open transaction", function () {
        $db = sqlite();
        $db->begin();
        $db->transaction(fn (SQL $db) => $db->query("INSERT INTO users (name) VALUES ('a')"));
        expect($db->inTransaction())->toBeTrue();
        $db->rollBack();

        expect($db->query("SELECT COUNT(*) FROM users")->one())->toBe(0);
    });

    it("supports manual begin and commit", function () {
        $db = sqlite();
        $db->begin()->query("INSERT INTO users (name) VALUES ('a')");
        $db->commit();
        expect($db->query("SELECT COUNT(*) FROM users")->one())->toBe(1);
    });
});
