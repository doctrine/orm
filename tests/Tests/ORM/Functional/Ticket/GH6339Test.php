<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Tests\Models\CMS\CmsArticle;
use Doctrine\Tests\Models\CMS\CmsUser;
use Doctrine\Tests\OrmFunctionalTestCase;

class GH6339Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->useModelSet('cms');

        parent::setUp();
    }

    public function testChangingAuthorAfterIndexedFetchJoin(): void
    {
        $author           = new CmsUser();
        $author->name     = 'Alice';
        $author->username = 'alice';

        $article        = new CmsArticle();
        $article->topic = 'News';
        $article->text  = 'Example';
        $article->setAuthor($author);

        $this->_em->persist($author);
        $this->_em->persist($article);
        $this->_em->flush();
        $this->_em->clear();

        $result = $this->_em->createQuery(
            'SELECT u, a FROM Doctrine\Tests\Models\CMS\CmsUser u JOIN u.articles a INDEX BY a.id',
        )->getSingleResult();
        self::assertInstanceOf(CmsUser::class, $result);

        $fetched = $result->articles->get($article->id);
        self::assertInstanceOf(CmsArticle::class, $fetched);

        $editor           = new CmsUser();
        $editor->name     = 'Bob';
        $editor->username = 'bob';
        $this->_em->persist($editor);
        $fetched->setAuthor($editor);
        $this->_em->flush();
        $this->_em->clear();

        $reloaded = $this->_em->find(CmsArticle::class, $article->id);
        self::assertInstanceOf(CmsArticle::class, $reloaded);
        self::assertSame($editor->id, $reloaded->user->id);
    }
}
